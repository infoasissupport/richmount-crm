<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Transfer;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DateSortTest extends TestCase
{
    use RefreshDatabase;

    private User $engineer;

    private User $admin;

    private Branch $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        $this->engineer = User::where('email', 'ali.khan@richmount.ae')->firstOrFail();
        $this->admin = User::where('role_name', 'super_admin')->firstOrFail();
        $this->branch = Branch::firstOrFail();
    }

    private function expense(string $number, string $date, string $status = 'approved', ?Project $project = null): Expense
    {
        return Expense::create([
            'expense_number' => $number,
            'project_id' => $project?->id,
            'branch_id' => $this->branch->id,
            'user_id' => $this->engineer->id,
            'category' => 'purchase',
            'vendor_name' => 'Sort Vendor',
            'date' => $date,
            'type' => 'cash',
            'subtotal' => 10,
            'vat_rate' => 0,
            'vat_amount' => 0,
            'grand_total' => 10,
            'status' => $status,
        ]);
    }

    private function transfer(string $number, string $date, string $status = 'pending'): Transfer
    {
        return Transfer::create([
            'transfer_number' => $number,
            'to_user_id' => $this->engineer->id,
            'branch_id' => $this->branch->id,
            'amount' => 10,
            'payment_method' => 'cash',
            'date' => $date,
            'status' => $status,
        ]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function engineerPages(): array
    {
        return [
            'petty cash' => ['/reports?type=cashbook&cash_sort='],
            'recorded bills' => ['/reports?type=spend&bill_sort='],
            'expense history' => ['/expenses?expense_sort='],
        ];
    }

    #[DataProvider('engineerPages')]
    public function test_expense_tables_follow_the_date_arrow(string $url): void
    {
        // the older bill is recorded last, so its id cannot stand in for the date
        $this->expense('EXP-SORT-NEW', '2099-03-02');
        $this->expense('EXP-SORT-OLD', '2001-03-01');
        $this->actingAs($this->engineer);

        $this->get($url.'asc')->assertOk()->assertSee('aria-sort="ascending"', false)->assertSeeInOrder(['EXP-SORT-OLD', 'EXP-SORT-NEW']);
        $this->get($url.'desc')->assertOk()->assertSee('aria-sort="descending"', false)->assertSeeInOrder(['EXP-SORT-NEW', 'EXP-SORT-OLD']);
        $this->get($url.'drop-table')->assertOk()->assertSeeInOrder(['EXP-SORT-NEW', 'EXP-SORT-OLD']);
    }

    public function test_transfers_and_work_flow_tables_sort_on_their_own(): void
    {
        $this->transfer('TRF-SORT-NEW', '2099-03-02');
        $this->transfer('TRF-SORT-OLD', '2001-03-01');
        $this->expense('EXP-SORT-NEW', '2099-03-02', 'rejected');
        $this->expense('EXP-SORT-OLD', '2001-03-01', 'rejected');

        $this->actingAs($this->engineer)->get('/reports?type=work&transfer_sort=asc')->assertOk()
            ->assertSeeInOrder(['TRF-SORT-OLD', 'TRF-SORT-NEW', 'EXP-SORT-NEW', 'EXP-SORT-OLD']);
        $this->get('/reports?type=work&rejected_sort=asc')->assertOk()
            ->assertSeeInOrder(['TRF-SORT-NEW', 'TRF-SORT-OLD', 'EXP-SORT-OLD', 'EXP-SORT-NEW']);

        $page = $this->actingAs($this->admin)->get('/expenses?transfer_sort=asc&transfer_search=TRF-SORT')->assertOk();
        $this->assertSame(['TRF-SORT-OLD', 'TRF-SORT-NEW'], $page->viewData('transfers')->pluck('transfer_number')->all());
    }

    public function test_leads_sort_by_the_lead_date_shown(): void
    {
        foreach (['LEAD-SORT-NEW' => '2099-03-02', 'LEAD-SORT-OLD' => '2001-03-01'] as $number => $date) {
            Lead::create([
                'lead_number' => $number,
                'customer_name' => 'Sort Client',
                'company_name' => 'Sort Client',
                'subject' => 'Sort lead',
                'branch_id' => $this->branch->id,
                'department' => 'interiors',
                'created_by_id' => $this->admin->id,
                'lead_date' => $date,
            ]);
        }
        $this->actingAs($this->admin);

        foreach (['/leads?search=LEAD-SORT', route('dashboard').'?period=all&search=LEAD-SORT'] as $url) {
            $this->get($url.'&lead_sort=asc')->assertOk()->assertSeeInOrder(['LEAD-SORT-OLD', 'LEAD-SORT-NEW']);
            $this->get($url.'&lead_sort=desc')->assertOk()->assertSeeInOrder(['LEAD-SORT-NEW', 'LEAD-SORT-OLD']);
        }
    }

    public function test_project_tables_quotations_audit_and_sync_log_accept_both_directions(): void
    {
        $project = Project::firstOrFail();
        $this->expense('EXP-SORT-NEW', '2099-03-02', 'approved', $project);
        $this->expense('EXP-SORT-OLD', '2001-03-01', 'approved', $project);
        $this->actingAs($this->admin);

        $first = fn (string $url, string $data, string $attribute) => $this->get($url)->assertOk()->viewData($data)->first()->{$attribute};
        $this->assertSame('EXP-SORT-OLD', $first(route('projects.show', $project).'?project_expense_sort=asc', 'projectExpenses', 'expense_number'));
        $this->assertSame('EXP-SORT-NEW', $first(route('projects.show', $project).'?project_expense_sort=desc', 'projectExpenses', 'expense_number'));

        $rows = fn (string $direction): array => $this->get(route('reports.project', $project).'?expense_sort='.$direction)->assertOk()->viewData('detail')['expense_rows']->items();
        $this->assertSame('EXP-SORT-OLD', $rows('asc')[0]['expense_number']);
        $this->assertSame('EXP-SORT-NEW', $rows('desc')[0]['expense_number']);

        foreach (['2099-01-01', '2001-01-01'] as $date) {
            AuditLog::create(['user_id' => $this->admin->id, 'action' => 'login', 'entity_type' => 'User', 'description' => 'Sort'])->forceFill(['created_at' => Carbon::parse($date)])->saveQuietly();
        }
        $this->assertSame('2001', $this->get('/users?audit_sort=asc')->assertOk()->viewData('auditLogs')->first()->created_at->format('Y'));

        foreach (['asc', 'desc'] as $direction) {
            foreach (['/quotations?quote_sort=', '/projects?since_sort=', '/zoho?log_sort=', '/reports?type=cash&cash_'.$this->engineer->id.'_sort=', route('projects.show', $project).'?po_issue_sort=', route('projects.show', $project).'?po_delivery_sort=', route('reports.project', $project).'?income_sort='] as $url) {
                $this->get($url.$direction)->assertOk()->assertSee('aria-sort="'.$direction.'ending"', false);
            }
        }
        $dates = $this->get('/quotations?quote_sort=asc')->viewData('quotations')->map(fn ($quote) => $quote->quote_date->toDateString())->all();
        $this->assertSame(collect($dates)->sort()->values()->all(), $dates);
    }

    public function test_filter_forms_and_downloads_keep_the_chosen_order(): void
    {
        $this->expense('EXP-SORT-NEW', '2099-03-02');
        $this->expense('EXP-SORT-OLD', '2001-03-01');
        $this->actingAs($this->engineer);

        $this->get('/expenses?expense_sort=asc')->assertSee('<input type="hidden" name="expense_sort" value="asc">', false);
        $this->get('/reports?type=cashbook&cash_sort=asc')->assertSee(e(route('reports.pdf', ['cash_sort' => 'asc', 'type' => 'cashbook'])), false);
        $this->get('/reports?type=cashbook&cash_sort[]=asc')->assertOk();
    }

    public function test_every_report_heading_sorts_its_table_both_ways(): void
    {
        $project = Project::firstOrFail();
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $this->expense('EXP-SORT-1', '2026-01-01', 'approved', $project);
        $this->expense('EXP-SORT-2', '2026-01-02');
        $pages = [
            [$this->engineer, '/reports?type=work', '&'],
            [$this->engineer, '/reports?type=spend', '&'],
            [$this->engineer, '/reports?type=cashbook', '&'],
            [$estimator, '/reports?type=work', '&'],
            [$estimator, '/reports?type=cash', '&'],
            [$this->admin, '/reports?type=cash', '&'],
            [$this->admin, route('reports.project', $project), '?'],
        ];

        foreach ($pages as [$user, $url, $join]) {
            $html = $this->actingAs($user)->get($url)->assertOk()->getContent();
            preg_match_all('/([a-z0-9_]+_sort)=([a-z_]+-asc)/', $html, $links, PREG_SET_ORDER);
            $this->assertNotEmpty($links);
            foreach (array_unique(array_column($links, 0)) as $link) {
                foreach ([$link, substr($link, 0, -3).'desc'] as $sort) {
                    $this->get($url.$join.$sort)->assertOk();
                }
            }
        }
    }

    public function test_report_tables_and_downloads_follow_the_chosen_column(): void
    {
        foreach (['EXP-SORT-MID' => 50, 'EXP-SORT-LOW' => 9, 'EXP-SORT-TOP' => 700] as $number => $amount) {
            $this->expense($number, '2026-01-01')->update(['grand_total' => $amount]);
        }
        $lowToHigh = ['EXP-SORT-LOW', 'EXP-SORT-MID', 'EXP-SORT-TOP'];
        $this->actingAs($this->engineer);

        foreach (['type=spend&bill_sort=amount', 'type=cashbook&cash_sort=out'] as $query) {
            $this->get("/reports?{$query}-asc")->assertOk()->assertSeeInOrder($lowToHigh);
            $this->get("/reports?{$query}-desc")->assertOk()->assertSeeInOrder(array_reverse($lowToHigh));
        }

        $file = $this->get(route('reports.export', ['type' => 'cashbook', 'cash_sort' => 'out-desc']))->assertOk()->baseResponse->getFile()->getPathname();
        $references = array_column(IOFactory::load($file)->getActiveSheet()->toArray(), 2);
        $this->assertSame(array_reverse($lowToHigh), array_values(array_filter($references, fn ($reference) => str_starts_with((string) $reference, 'EXP-SORT'))));

        // a column that isn't in the table is ignored
        $this->get('/reports?type=spend&bill_sort=password-asc')->assertOk();
    }

    public function test_petty_cash_page_and_pdf_have_totals_and_the_closing_balance(): void
    {
        $this->expense('EXP-SORT-1', '2026-01-01')->update(['grand_total' => 50]);
        $this->expense('EXP-SORT-2', '2026-01-02')->update(['grand_total' => 700]);
        $service = app(ReportService::class);
        $history = $service->engineerCashLedger($this->engineer)['history'];
        $report = $service->pettyCashReport($this->engineer, array_reverse($history));

        [$debit, $credit, $closing] = array_column($report['tables'][0]['totals'], 'value');
        $this->assertGreaterThanOrEqual(750.0, $credit);
        $this->assertSame(round($debit - $credit, 2), $closing);
        $this->assertSame(last($history)['balance'], $closing);

        $totals = ['Total Debit', number_format($debit, 2), 'Total Credit', number_format($credit, 2), 'Closing Balance', number_format($closing, 2)];
        $this->view('pdf.report', ['report' => $report, 'user' => $this->engineer])->assertSeeInOrder($totals);
        $this->actingAs($this->engineer)->get('/reports?type=cashbook')->assertOk()->assertSeeInOrder($totals);
        $this->actingAs($this->admin)->get('/reports?type=cash')->assertOk()->assertSeeInOrder([$this->engineer->name, ...$totals]);
    }

    public function test_detailed_leads_sort_by_people_and_quote_value(): void
    {
        $estimator = User::where('role_name', 'estimation')->firstOrFail();
        $this->actingAs($estimator);

        $leads = fn (string $sort) => $this->get('/reports?type=work&lead_sort='.$sort)->assertOk()->viewData('leads')->getCollection();
        $this->assertNotEmpty($leads('client-asc'));

        $values = $leads('quote_value-desc')->map(fn (Lead $lead): float => (float) $lead->latestQuotation?->grand_total)->all();
        $this->assertSame(collect($values)->sortDesc()->values()->all(), $values);

        $names = $leads('engineer-asc')->map(fn (Lead $lead): string => (string) $lead->assignedEngineer?->name)->all();
        $this->assertSame(collect($names)->sort()->values()->all(), $names);
    }
}
