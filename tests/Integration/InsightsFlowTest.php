<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Infrastructure\Persistence\ParticipantRepository;
use App\Tests\Support\FakeAiClient;
use App\Tests\Support\WebRequests;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Purchases analytics, budgets, recurring suggestions and the AI month review end to end; "today" is 2026-11-10.
 */
final class InsightsFlowTest extends KernelTestCase
{
    use WebRequests;

    private const string KEY = 'sk-ant-api03-test-key-1234';

    private KernelInterface $app;
    private Connection $db;
    private FakeAiClient $ai;
    private int $anna;

    protected function setUp(): void
    {
        $this->app = self::bootKernel();
        $this->db  = self::getContainer()->get(Connection::class);
        $ai        = self::getContainer()->get(FakeAiClient::class);
        self::assertInstanceOf(FakeAiClient::class, $ai);
        $this->ai = $ai;

        $this->db->executeStatement(
            'TRUNCATE app_setting, month_review, receipt, expense, settlement, exchange_rate, participant, category '
            . 'RESTART IDENTITY CASCADE',
        );
        (new CommandTester((new Application($this->app))->find('app:seed')))->execute([]);

        $participants = self::getContainer()->get(ParticipantRepository::class);
        self::assertInstanceOf(ParticipantRepository::class, $participants);
        $this->anna = $participants->create('Анна', null)->id;
        $participants->create('Борис', null);

        $this->post('/settings/ai', ['provider' => 'claude', 'key' => ['claude' => self::KEY], 'model' => []]);
    }

    public function testPurchasesAnalyticsAndLabellingOldPositions(): void
    {
        $this->savedReceipt([
            ['name' => 'Молоко 2,5%', 'quantity' => '2', 'price' => '600', 'product' => 'молоко', 'group' => 'dairy'],
            ['name' => 'Сок яблочный', 'quantity' => '1', 'amount' => '900'],
        ], '300');

        $page = (string) $this->get('/analytics?n=1')->getContent();
        self::assertStringContainsString('Что берём чаще всего', $page);
        self::assertStringContainsString('молоко', $page);
        self::assertStringContainsString('Молочка и яйца', $page);
        self::assertStringContainsString('Позиций без товара и группы: 1', $page);
        self::assertStringContainsString('На доставку и сервисные сборы ушло', $page);

        $this->ai->answers['products'] = ['items' => [['n' => '1', 'product' => 'сок', 'group' => 'drinks']]];
        $labelled                      = $this->post('/analytics/purchases/label', []);

        self::assertSame(302, $labelled->getStatusCode());
        self::assertStringContainsString('ok=labelled', (string) $labelled->headers->get('Location'));
        self::assertStringContainsString('1. Сок яблочный', (string) $this->ai->lastRequest()?->text);
        self::assertSame(
            ['сок', 'drinks'],
            array_values((array) $this->db->fetchAssociative(
                "SELECT product, product_group FROM receipt_item WHERE name = 'Сок яблочный'",
            )),
        );
        self::assertStringNotContainsString('Позиций без товара', (string) $this->get('/analytics')->getContent());
    }

    public function testBudgetIsShownOnTheDashboardWithTheForecast(): void
    {
        $groceries = $this->db->fetchAssociative("SELECT id, title FROM category WHERE code = 'groceries'");
        self::assertIsArray($groceries);

        $bad = $this->post('/categories/' . $groceries['id'], [
            'title'    => $groceries['title'],
            'keywords' => 'ашан',
            'budget'   => 'много',
        ]);
        self::assertSame(422, $bad->getStatusCode());

        $this->post('/categories/' . $groceries['id'], [
            'title'    => $groceries['title'],
            'keywords' => 'ашан',
            'budget'   => '2000',
        ]);
        self::assertSame(2000, (int) $this->db->fetchOne('SELECT amount_minor FROM category_budget'));

        $this->savedReceipt([
            ['name' => 'Хлеб', 'quantity' => '1', 'amount' => '2500', 'product' => 'хлеб', 'group' => 'bakery'],
        ]);

        $dashboard = (string) $this->get('/')->getContent();
        self::assertStringContainsString('Бюджеты', $dashboard);
        self::assertStringContainsString('Лимит превышен на', $dashboard);
        self::assertStringContainsString('К концу месяца ~', $dashboard);

        $this->post('/categories/' . $groceries['id'], [
            'title'    => $groceries['title'],
            'keywords' => 'ашан',
            'budget'   => '',
        ]);
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM category_budget'));
    }

    public function testMonthlyPaymentTypedByHandIsSuggestedAsRecurring(): void
    {
        foreach (['05.09.2026', '05.10.2026', '05.11.2026'] as $day) {
            $this->post('/expenses', ['text' => "5000 нетфликс {$day}", 'payer' => (string) $this->anna]);
        }

        $page = (string) $this->get('/recurring')->getContent();
        self::assertStringContainsString('Похоже на регулярные', $page);
        self::assertStringContainsString('нетфликс', $page);

        $latest = (int) $this->db->fetchOne("SELECT id FROM expense WHERE spent_at = '2026-11-05'");
        $this->post('/expenses/' . $latest . '/recurring', []);

        self::assertStringNotContainsString('Похоже на регулярные', (string) $this->get('/recurring')->getContent());
    }

    public function testMonthReviewIsWrittenAndKept(): void
    {
        $empty = $this->post('/analytics/review', ['month' => '2026-10']);
        self::assertSame(422, $empty->getStatusCode());
        self::assertStringContainsString('разбирать нечего', (string) $empty->getContent());

        $this->post('/expenses', ['text' => '17000 продукты 05.11.2026', 'payer' => (string) $this->anna]);
        $this->ai->answers['month_review'] = [
            'summary' => 'Ноябрь спокойный: 17 000 на продукты.',
            'points'  => ['Продукты — единственная трата.', ''],
        ];

        $done = $this->post('/analytics/review', ['month' => '2026-11']);
        self::assertSame(302, $done->getStatusCode());
        self::assertStringContainsString('Продукты: 17000', (string) $this->ai->lastRequest()?->text);

        $page = (string) $this->get('/analytics?n=1')->getContent();
        self::assertStringContainsString('Ноябрь спокойный', $page);
        self::assertStringContainsString('Продукты — единственная трата.', $page);
        self::assertStringContainsString('Обновить разбор', $page);
    }

    public function testAnalyticsStepsThroughPeriodsOfTheSameLength(): void
    {
        $month = (string) $this->get('/analytics?n=1')->getContent();
        self::assertStringContainsString('/analytics?from=2026-10&amp;to=2026-10', $month);
        self::assertStringContainsString('monthbar__step--off', $month);
        self::assertStringNotContainsString('к текущему', $month);

        $earlier = (string) $this->get('/analytics?from=2026-09&to=2026-09')->getContent();
        self::assertStringContainsString('/analytics?from=2026-10&amp;to=2026-10', $earlier);
        self::assertStringContainsString('/analytics?from=2026-08&amp;to=2026-08', $earlier);
        self::assertStringContainsString('к текущему', $earlier);

        $quarter = (string) $this->get('/analytics?n=3')->getContent();
        self::assertStringContainsString('/analytics?from=2026-06&amp;to=2026-08', $quarter);

        self::assertStringNotContainsString('monthbar__step', (string) $this->get('/analytics?all=1')->getContent());
    }

    /**
     * @param list<array<string, string>> $items
     */
    private function savedReceipt(array $items, string $delivery = ''): void
    {
        $this->post('/purchases/blank', []);
        $id = (int) $this->db->fetchOne('SELECT MAX(id) FROM receipt');

        $this->post('/purchases/' . $id, [
            'store'    => 'SAS',
            'date'     => '2026-11-09',
            'currency' => 'AMD',
            'delivery' => $delivery,
            'payer'    => (string) $this->anna,
            'split'    => 'equal',
            'items'    => $items,
        ]);
    }
}
