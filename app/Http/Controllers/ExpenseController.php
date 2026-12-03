<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\InventoryDocument;
use App\Models\Sale;
use App\Models\Supplier;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ExpenseController extends Controller
{
    public function index(Request $request)
    {
        [$from, $to] = $this->range($request);

        $category = (string) $request->query('category', '');
        if (! in_array($category, [Expense::CATEGORY_PURCHASES, Expense::CATEGORY_MISCELLANEOUS], true)) {
            $category = '';
        }

        $search = trim((string) $request->query('q', ''));
        $like = '%'.mb_strtolower($search).'%';

        $inRange = Expense::query()->whereDate('date', '>=', $from)->whereDate('date', '<=', $to);

        $purchases = Quantity::round((clone $inRange)->where('category', Expense::CATEGORY_PURCHASES)->sum('amount'));
        $miscellaneous = Quantity::round((clone $inRange)->where('category', Expense::CATEGORY_MISCELLANEOUS)->sum('amount'));
        $overall = Quantity::round($purchases + $miscellaneous);
        $sales = Quantity::round(Sale::whereDate('created_at', '>=', $from)->whereDate('created_at', '<=', $to)->sum('total'));

        $summary = [
            'purchases' => $purchases,
            'miscellaneous' => $miscellaneous,
            'overall' => $overall,
            'sales' => $sales,
            'net' => Quantity::round($sales - $overall),
            'from' => $from,
            'to' => $to,
        ];

        $expenses = (clone $inRange)
            ->when($category !== '', fn ($query) => $query->where('category', $category))
            ->when($search !== '', function ($query) use ($like) {
                $query->where(function ($query) use ($like) {
                    $query->whereRaw('LOWER(item) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(reference) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(notes) LIKE ?', [$like]);
                });
            })
            ->with(['receipt:id,reference,partner_name,status', 'supplier:id,name'])
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $itemSuggestions = Expense::query()
            ->select('item')
            ->whereNotNull('item')
            ->distinct()
            ->orderBy('item')
            ->limit(100)
            ->pluck('item');

        $receipts = InventoryDocument::ofType(InventoryDocument::TYPE_RECEIPT)
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'reference', 'partner_name', 'scheduled_date', 'status']);

        return view('expenses.index', compact(
            'expenses',
            'summary',
            'category',
            'search',
            'itemSuggestions',
            'receipts'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'category' => ['required', 'in:purchases,miscellaneous'],
            'item' => ['nullable', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000000', 'decimal:0,2'],
            'reference' => ['nullable', 'string', 'max:255'],
            'inventory_document_id' => ['nullable', 'integer', 'exists:inventory_documents,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! empty($data['inventory_document_id'])) {
            $receipt = InventoryDocument::whereKey($data['inventory_document_id'])
                ->where('type', InventoryDocument::TYPE_RECEIPT)
                ->first();

            if (! $receipt) {
                throw ValidationException::withMessages([
                    'inventory_document_id' => 'Choose a receipt to link this purchase expense to.',
                ]);
            }

            $data['supplier_id'] = $receipt->supplier_id;
        } elseif (! empty($data['reference'])) {
            $data['supplier_id'] = Supplier::whereRaw('LOWER(name) = ?', [mb_strtolower(trim($data['reference']))])->value('id');
        }

        $data['item'] = $data['item'] ?? null;
        $data['reference'] = $data['reference'] ?? null;
        $data['notes'] = $data['notes'] ?? null;
        $data['user_id'] = $request->user()?->id;

        Expense::create($data);

        $date = Carbon::parse($data['date']);

        return redirect()->route('expenses.index', [
            'from' => $date->copy()->startOfMonth()->toDateString(),
            'to' => $date->copy()->endOfMonth()->toDateString(),
        ])->with('swal', [
            'icon' => 'success',
            'title' => 'Expense recorded',
            'text' => ($data['item'] ?: 'Expense').' was added to '.($data['category'] === Expense::CATEGORY_PURCHASES ? 'Purchases' : 'Miscellaneous').'.',
        ]);
    }

    public function destroy(Expense $expense)
    {
        $item = $expense->item;
        $expense->delete();

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Expense removed',
            'text' => ($item ?: 'Expense').' was deleted.',
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Request $request): array
    {
        $from = (string) $request->query('from', today()->startOfMonth()->toDateString());
        $to = (string) $request->query('to', today()->toDateString());

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $from = today()->startOfMonth()->toDateString();
        }

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $to = today()->toDateString();
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
