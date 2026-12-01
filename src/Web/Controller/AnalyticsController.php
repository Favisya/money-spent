<?php

declare(strict_types=1);

namespace App\Web\Controller;

use App\Application\Ai\Assistant;
use App\Application\Analytics\AnalysisPeriod;
use App\Application\Analytics\AnalyticsService;
use App\Application\Analytics\Purchase\PurchaseAnalytics;
use App\Application\Analytics\Review\MonthReviewer;
use App\Application\Clock\LocalCalendar;
use App\Application\Purchase\ProductLabeler;
use App\Application\Report\MonthPeriod;
use App\Application\UserError;
use App\Infrastructure\Persistence\ParticipantRepository;
use App\Web\Analytics\AnalyticsViewBuilder;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class AnalyticsController extends AbstractController
{
    private const int DEFAULT_MONTHS  = 12;
    private const array PRESET_MONTHS = [1, 3, 6, 12];
    private const int AI_SECONDS      = 170;
    private const array NOTICES       = [
        'labelled'         => 'Позиции размечены: товары и группы учтены в аналитике.',
        'nothing_labelled' => 'Размечать нечего: ИИ не вернул ни одной позиции.',
        'reviewed'         => 'Разбор месяца готов.',
    ];

    public function __construct(
        private readonly AnalyticsService $analytics,
        private readonly AnalyticsViewBuilder $views,
        private readonly LocalCalendar $calendar,
        private readonly ParticipantRepository $participants,
        private readonly PurchaseAnalytics $purchases,
        private readonly ProductLabeler $labeler,
        private readonly MonthReviewer $reviewer,
        private readonly Assistant $assistant,
    ) {
    }

    #[Route('/analytics', name: 'web_analytics', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($this->participants->all() === []) {
            return $this->redirectToRoute('web_participants');
        }

        return $this->page($request, ['notice' => self::NOTICES[$request->query->getString('ok')] ?? null]);
    }

    /**
     * Positions saved before products were labelled get their product and group from the model.
     */
    #[Route('/analytics/purchases/label', name: 'web_analytics_label', methods: ['POST'])]
    public function label(Request $request): Response
    {
        set_time_limit(self::AI_SECONDS);

        try {
            $labelled = $this->labeler->label($request->getLocale());
        } catch (UserError $exception) {
            return $this->page($request, ['aiError' => $exception], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->redirectToRoute('web_analytics', [
            ...$request->query->all(),
            'ok'        => $labelled > 0 ? 'labelled' : 'nothing_labelled',
            '_fragment' => 'purchases',
        ]);
    }

    /**
     * A short review of a month written by the chosen model, kept until it is asked for again.
     */
    #[Route('/analytics/review', name: 'web_analytics_review', methods: ['POST'])]
    public function review(Request $request): Response
    {
        set_time_limit(self::AI_SECONDS);

        try {
            $month = MonthPeriod::fromArgument($request->request->getString('month'), $this->calendar->today());
            $this->reviewer->review($month, $request->getLocale());
        } catch (UserError $exception) {
            return $this->page($request, ['reviewError' => $exception], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->redirectToRoute('web_analytics', [
            ...$request->query->all(),
            'ok'        => 'reviewed',
            '_fragment' => 'review',
        ]);
    }

    /**
     * @param array<string, mixed> $state
     */
    private function page(Request $request, array $state, int $status = Response::HTTP_OK): Response
    {
        $error = null;

        try {
            $period = $this->period($request);
        } catch (UserError $exception) {
            $period = $this->lastMonths(self::DEFAULT_MONTHS);
            $error  = $exception;
        }

        $who = $request->query->getString('who');

        $current = MonthPeriod::containing($this->calendar->today());
        $all     = $request->query->getBoolean('all');
        $next    = $period->next();

        return $this->render('web/analytics.html.twig', [
            'prevPeriod'  => $all ? null : $period->previous(),
            'nextPeriod'  => $all || $next->to->isAfter($current) ? null : $next,
            'isLatest'    => $all || $period->to->key() === $current->key(),
            'view'        => $this->views->build($this->analytics->analyze($period, $who === '' ? null : $who)),
            'purchases'   => $this->purchases->analyze($period),
            'review'      => $this->reviewer->latest($period->to, $request->getLocale()),
            'aiReady'     => $this->assistant->isReady(),
            'months'      => $request->query->getInt('n'),
            'all'         => $request->query->getBoolean('all'),
            'error'       => $error,
            'notice'      => null,
            'aiError'     => null,
            'reviewError' => null,
            ...$state,
        ], new Response(status: $status));
    }

    private function period(Request $request): AnalysisPeriod
    {
        if ($request->query->getBoolean('all')) {
            return $this->analytics->allTime();
        }

        $from = $request->query->getString('from');
        $to   = $request->query->getString('to');

        if ($from !== '' || $to !== '') {
            $today = $this->calendar->today();

            return new AnalysisPeriod(
                MonthPeriod::fromArgument($from === '' ? $to : $from, $today),
                MonthPeriod::fromArgument($to, $today),
            );
        }

        $months = $request->query->getInt('n', self::DEFAULT_MONTHS);

        if (!in_array($months, self::PRESET_MONTHS, true)) {
            throw new UserError('Такого периода нет.');
        }

        return $this->lastMonths($months);
    }

    private function lastMonths(int $count): AnalysisPeriod
    {
        return AnalysisPeriod::lastMonths(MonthPeriod::containing($this->calendar->today()), $count);
    }
}
