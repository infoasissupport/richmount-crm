<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GlobalSearchController extends Controller
{
    private const PER_GROUP = 5;

    /**
     * Header search: matching records the user is allowed to see, grouped by type.
     * Responds with {"groups": [{label, icon, items: [{title, subtitle, url}]}]}.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['groups' => []]);
        }

        $like = '%'.addcslashes($term, '\\%_').'%';
        $user = $request->user();

        $groups = array_values(array_filter([
            $this->leads($user, $like),
            $this->quotations($user, $like),
            $this->projects($user, $like),
            $this->invoices($user, $like),
            $this->expenses($user, $like),
        ], fn (array $group) => $group['items'] !== []));

        return response()->json(['groups' => $groups]);
    }

    /**
     * @return array{label: string, icon: string, items: array<int, array{title: string, subtitle: string, url: string}>}
     */
    private function leads(User $user, string $like): array
    {
        $items = ! $user->can('leads.view') ? [] : Lead::accessibleBy($user)
            ->where(fn (Builder $q) => $q->where('lead_number', 'like', $like)
                ->orWhere('company_name', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('contact_person', 'like', $like)
                ->orWhere('subject', 'like', $like)
                ->orWhere('rfq_number', 'like', $like))
            ->latest()
            ->take(self::PER_GROUP)
            ->get()
            ->map(fn (Lead $lead) => [
                'entity_type' => 'lead',
                'entity_id' => $lead->id,
                'title' => "{$lead->lead_number} · {$lead->company_name}",
                'subtitle' => collect([$lead->subject, $lead->status])->filter()->implode(' · '),
                'url' => route('leads.show', $lead),
            ])->all();

        return ['label' => 'Leads', 'icon' => 'users', 'items' => $items];
    }

    /**
     * @return array{label: string, icon: string, items: array<int, array{title: string, subtitle: string, url: string}>}
     */
    private function quotations(User $user, string $like): array
    {
        $items = ! $user->can('quotes.view') ? [] : Quotation::accessibleBy($user)
            ->with('lead')
            ->where(fn (Builder $q) => $q->where('quote_number', 'like', $like)
                ->orWhereHas('lead', fn (Builder $lq) => $lq->where('company_name', 'like', $like)
                    ->orWhere('subject', 'like', $like)))
            ->latest()
            ->take(self::PER_GROUP)
            ->get()
            ->map(fn (Quotation $quote) => [
                'entity_type' => 'quotation',
                'entity_id' => $quote->id,
                'title' => $quote->displayNumber('Draft Quote').($quote->lead ? " · {$quote->lead->company_name}" : ''),
                'subtitle' => 'AED '.number_format((float) $quote->grand_total, 2).' · '.ucfirst((string) $quote->status),
                'url' => route('quotations.builder', ['id' => $quote->id, 'preview' => 1]),
            ])->all();

        return ['label' => 'Quotations', 'icon' => 'file-text', 'items' => $items];
    }

    /**
     * @return array{label: string, icon: string, items: array<int, array{title: string, subtitle: string, url: string}>}
     */
    private function projects(User $user, string $like): array
    {
        $items = ! $user->can('projects.view') ? [] : Project::accessibleBy($user)
            ->where(fn (Builder $q) => $q->where('project_number', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhere('client_name', 'like', $like)
                ->orWhere('client_po_number', 'like', $like))
            ->latest()
            ->take(self::PER_GROUP)
            ->get()
            ->map(fn (Project $project) => [
                'entity_type' => 'project',
                'entity_id' => $project->id,
                'title' => "{$project->project_number} · {$project->name}",
                'subtitle' => collect([$project->client_name, $project->statusLabel()])->filter()->implode(' · '),
                'url' => route('projects.show', $project),
            ])->all();

        return ['label' => 'Projects', 'icon' => 'briefcase', 'items' => $items];
    }

    /**
     * @return array{label: string, icon: string, items: array<int, array{title: string, subtitle: string, url: string}>}
     */
    private function invoices(User $user, string $like): array
    {
        $items = ! $user->can('invoices.view') ? [] : Invoice::accessibleBy($user)
            ->with('project')
            ->where('invoice_number', 'like', $like)
            ->whereHas('project')
            ->latest()
            ->take(self::PER_GROUP)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'entity_type' => 'project',
                'entity_id' => $invoice->project_id,
                'title' => $invoice->invoice_number,
                'subtitle' => "{$invoice->project->project_number} · AED ".number_format((float) $invoice->grand_total, 2),
                'url' => route('projects.show', $invoice->project),
            ])->all();

        return ['label' => 'Invoices', 'icon' => 'invoice', 'items' => $items];
    }

    /**
     * @return array{label: string, icon: string, items: array<int, array{title: string, subtitle: string, url: string}>}
     */
    private function expenses(User $user, string $like): array
    {
        $items = ! $user->can('expenses.view') ? [] : Expense::accessibleBy($user)
            ->where(fn (Builder $q) => $q->where('expense_number', 'like', $like)
                ->orWhere('vendor_name', 'like', $like)
                ->orWhere('bill_number', 'like', $like))
            ->latest()
            ->take(self::PER_GROUP)
            ->get()
            ->map(fn (Expense $expense) => [
                'entity_type' => 'expense',
                'entity_id' => $expense->id,
                'title' => $expense->expense_number.($expense->vendor_name ? " · {$expense->vendor_name}" : ''),
                'subtitle' => 'AED '.number_format((float) $expense->grand_total, 2).' · '.ucfirst((string) $expense->status),
                'url' => $user->usesAccountantFinanceLayout()
                    ? route('finance.index', ['search' => $expense->expense_number]).'#expensesTable'
                    : route('expenses.index', ['search' => $expense->expense_number]),
            ])->all();

        return ['label' => 'Expenses', 'icon' => 'receipt', 'items' => $items];
    }
}
