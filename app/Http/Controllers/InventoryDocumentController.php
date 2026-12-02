<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\InventoryDocument;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Support\Quantity;
use App\Support\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InventoryDocumentController extends Controller
{
    public function index(Request $request)
    {
        $type = $this->type($request);
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $query = InventoryDocument::ofType($type)->withCount('items');

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($query) use ($like) {
                $query->whereRaw('LOWER(reference) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(partner_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(source_document) LIKE ?', [$like]);
            });
        }

        if (in_array($status, $this->statuses(), true)) {
            $query->where('status', $status);
        }

        $documents = $query->latest('id')->paginate(12)->withQueryString();

        $counts = [
            'total' => InventoryDocument::ofType($type)->count(),
            'draft' => InventoryDocument::ofType($type)->where('status', InventoryDocument::STATUS_DRAFT)->count(),
            'ready' => InventoryDocument::ofType($type)->where('status', InventoryDocument::STATUS_READY)->count(),
            'done' => InventoryDocument::ofType($type)->where('status', InventoryDocument::STATUS_DONE)->count(),
        ];

        return view('inventory.documents.index', compact('documents', 'type', 'search', 'status', 'counts'));
    }

    public function create(Request $request)
    {
        $type = $this->type($request);

        $document = new InventoryDocument([
            'type' => $type,
            'operation_type' => $this->defaultOperationType($type),
            'scheduled_date' => today(),
            'status' => InventoryDocument::STATUS_DRAFT,
        ]);

        return $this->form($type, $document);
    }

    public function store(Request $request)
    {
        return $this->persist($request, $this->type($request), null);
    }

    public function show(Request $request, InventoryDocument $document)
    {
        $this->ensureType($request, $document);
        $document->load('items.product');

        return $this->form($document->type, $document);
    }

    public function update(Request $request, InventoryDocument $document)
    {
        $this->ensureType($request, $document);

        return $this->persist($request, $document->type, $document);
    }

    private function persist(Request $request, string $type, ?InventoryDocument $document): mixed
    {
        $action = (string) $request->input('action', 'save');

        if ($action === 'cancel') {
            if (! $document?->exists) {
                return redirect()->route($this->routeName($type, 'index'))->with('swal', [
                    'icon' => 'info',
                    'title' => 'Draft discarded',
                    'text' => 'No inventory document was created.',
                ]);
            }

            if ($document->status === InventoryDocument::STATUS_DONE) {
                return redirect()->route($this->routeName($type, 'show'), $document)->with('swal', [
                    'icon' => 'error',
                    'title' => 'Cannot cancel a completed document',
                    'text' => 'Validated stock movements cannot be reversed by cancelling.',
                ]);
            }

            if ($document->status !== InventoryDocument::STATUS_CANCELLED) {
                $document->update(['status' => InventoryDocument::STATUS_CANCELLED]);
            }

            return redirect()->route($this->routeName($type, 'show'), $document)->with('swal', [
                'icon' => 'success',
                'title' => 'Document cancelled',
                'text' => $document->reference.' has been cancelled.',
            ]);
        }

        if ($document && ! $document->is_editable) {
            throw ValidationException::withMessages([
                'document' => 'This document can no longer be edited.',
            ]);
        }

        $request->merge([
            'operation_type' => $request->input('operation_type', $this->defaultOperationType($type)),
            'scheduled_date' => $request->input('scheduled_date', today()->toDateString()),
        ]);

        $data = $request->validate([
            'partner_name' => ['required', 'string', 'max:150'],
            'operation_type' => ['required', 'string', 'max:60'],
            'scheduled_date' => ['required', 'date'],
            'source_document' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.demand' => ['required', 'numeric', 'min:0.01', 'max:100000000', 'decimal:0,2'],
            'items.*.unit_type' => ['nullable', 'string', 'max:50'],
        ]);

        $lines = $this->normalizeLines($data['items']);
        $userId = $request->user()?->id;

        $document = DB::transaction(function () use ($data, $lines, $document, $type, $action, $userId) {
            $document ??= new InventoryDocument([
                'type' => $type,
                'reference' => 'TMP-'.Str::uuid(),
                'status' => InventoryDocument::STATUS_DRAFT,
                'user_id' => $userId,
            ]);

            $partner = $type === InventoryDocument::TYPE_RECEIPT
                ? Supplier::forName($data['partner_name'])
                : Customer::forName($data['partner_name']);

            $document->fill([
                'type' => $type,
                'partner_name' => $partner->name,
                'supplier_id' => $type === InventoryDocument::TYPE_RECEIPT ? $partner->id : null,
                'customer_id' => $type === InventoryDocument::TYPE_DELIVERY ? $partner->id : null,
                'operation_type' => $data['operation_type'],
                'scheduled_date' => $data['scheduled_date'],
                'source_document' => $data['source_document'] ?? null,
            ]);

            if (! $document->exists) {
                $document->save();
                $document->reference = $this->reference($type, $document->id);
                $document->save();
            }

            $document->items()->delete();
            foreach ($lines as $line) {
                $document->items()->create([
                    'product_id' => $line['product']->id,
                    'description' => $line['description'],
                    'unit_type' => $line['unit_type'],
                    'demand' => $line['demand'],
                ]);
            }

            if ($action === 'validate') {
                $this->applyStock($document, $lines, $userId);
                $document->status = InventoryDocument::STATUS_DONE;
                $document->validated_at = now();
            } elseif ($action === 'ready' && $document->status === InventoryDocument::STATUS_DRAFT) {
                $document->status = InventoryDocument::STATUS_READY;
            } elseif ($action === 'save' && ! $document->exists) {
                $document->status = InventoryDocument::STATUS_DRAFT;
            }

            $document->save();

            return $document;
        });

        $swal = match ($action) {
            'validate' => [
                'icon' => 'success',
                'title' => $type === InventoryDocument::TYPE_RECEIPT ? 'Receipt validated' : 'Delivery validated',
                'text' => $type === InventoryDocument::TYPE_RECEIPT
                    ? 'Received quantities were added to inventory.'
                    : 'Delivered quantities were deducted from inventory.',
            ],
            'ready' => [
                'icon' => 'success',
                'title' => $type === InventoryDocument::TYPE_RECEIPT ? 'Receipt is ready' : 'Delivery is ready',
                'text' => 'The document is now marked as To Do.',
            ],
            default => [
                'icon' => 'success',
                'title' => 'Draft saved',
                'text' => $document->reference.' was saved.',
            ],
        };

        return redirect()->route($this->routeName($type, 'show'), $document)->with('swal', $swal);
    }

    /**
     * Merge duplicate products and resolve unit types from the product master.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array{product: Product, description: ?string, unit_type: string, demand: float}>
     */
    private function normalizeLines(array $items): array
    {
        $products = Product::whereIn('id', array_map('intval', array_column($items, 'product_id')))
            ->get()
            ->keyBy('id');

        $lines = [];

        foreach ($items as $item) {
            $product = $products->get((int) $item['product_id']);

            if (! $product) {
                throw ValidationException::withMessages([
                    'items' => 'One of the selected products no longer exists.',
                ]);
            }

            $demand = Quantity::round($item['demand']);

            if (isset($lines[$product->id])) {
                $lines[$product->id]['demand'] = Quantity::round($lines[$product->id]['demand'] + $demand);

                continue;
            }

            $lines[$product->id] = [
                'product' => $product,
                'description' => $item['description'] ?? null,
                'unit_type' => $product->unit_type ?: ($item['unit_type'] ?? ''),
                'demand' => $demand,
            ];
        }

        return array_values($lines);
    }

    /**
     * Apply a receipt or delivery to stock and write the movement history.
     *
     * @param  array<int, array{product: Product, description: ?string, unit_type: string, demand: float}>  $lines
     */
    private function applyStock(InventoryDocument $document, array $lines, ?int $userId): void
    {
        $products = Product::whereIn('id', array_map(fn ($line) => $line['product']->id, $lines))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $shortages = [];

        foreach ($lines as $line) {
            $product = $products->get($line['product']->id);

            if ($document->type === InventoryDocument::TYPE_DELIVERY && $product->stock < $line['demand']) {
                $shortages[] = $product->name.' (on hand '.Quantity::format($product->stock).', demand '.Quantity::format($line['demand']).')';
            }
        }

        if ($shortages) {
            throw ValidationException::withMessages([
                'items' => 'Not enough stock to validate this delivery: '.implode('; ', $shortages).'.',
            ]);
        }

        foreach ($lines as $line) {
            $product = $products->get($line['product']->id);
            $before = Quantity::round($product->stock);
            $after = $document->type === InventoryDocument::TYPE_RECEIPT
                ? Quantity::round($before + $line['demand'])
                : Quantity::round($before - $line['demand']);

            $product->stock = $after;
            $product->save();

            StockLedger::record(
                $product,
                $before,
                $after,
                $document->type === InventoryDocument::TYPE_RECEIPT
                    ? StockMovement::TYPE_RECEIPT
                    : StockMovement::TYPE_DELIVERY,
                $document->reference,
                $userId,
                $document->type === InventoryDocument::TYPE_RECEIPT
                    ? 'Received from '.$document->partner_name.'.'
                    : 'Delivered to '.$document->partner_name.'.'
            );
        }
    }

    private function form(string $type, InventoryDocument $document): mixed
    {
        $isNew = ! $document->exists;
        $readOnly = ! $isNew && ! $document->is_editable;
        $plural = $this->plural($type);
        $partnerOptions = $type === InventoryDocument::TYPE_RECEIPT
            ? Supplier::orderBy('name')->pluck('name')
            : Customer::orderBy('name')->pluck('name');

        $products = Product::orderBy('id')->get()->map(fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'internal_reference' => $product->internal_reference,
            'unit_type' => $product->unit_type,
            'stock' => Quantity::round($product->stock),
        ])->values();

        return view('inventory.documents.form', [
            'document' => $document,
            'type' => $type,
            'plural' => $plural,
            'isNew' => $isNew,
            'readOnly' => $readOnly,
            'partnerOptions' => $partnerOptions,
            'products' => $products,
            'operationTypes' => $this->operationTypes($type),
            'actionUrl' => $isNew
                ? route($this->routeName($type, 'store'))
                : route($this->routeName($type, 'update'), $document),
            'indexUrl' => route($this->routeName($type, 'index')),
            'method' => $isNew ? 'POST' : 'PUT',
        ]);
    }

    private function type(Request $request): string
    {
        $type = (string) $request->route('type');

        if (! in_array($type, [InventoryDocument::TYPE_RECEIPT, InventoryDocument::TYPE_DELIVERY], true)) {
            abort(404);
        }

        return $type;
    }

    private function ensureType(Request $request, InventoryDocument $document): void
    {
        if ($document->type !== $this->type($request)) {
            abort(404);
        }
    }

    private function plural(string $type): string
    {
        return $type === InventoryDocument::TYPE_RECEIPT ? 'receipts' : 'deliveries';
    }

    private function routeName(string $type, string $action): string
    {
        return 'inventory.'.$this->plural($type).'.'.$action;
    }

    private function reference(string $type, int $id): string
    {
        return ($type === InventoryDocument::TYPE_RECEIPT ? 'RCPT-' : 'DEL-').str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    private function defaultOperationType(string $type): string
    {
        return $type === InventoryDocument::TYPE_RECEIPT ? 'Receipts' : 'Delivery Orders';
    }

    /**
     * @return array<int, string>
     */
    private function operationTypes(string $type): array
    {
        return $type === InventoryDocument::TYPE_RECEIPT
            ? ['Receipts', 'Purchase Order', 'Vendor Return']
            : ['Delivery Orders', 'Internal Transfer', 'Customer Return'];
    }

    /**
     * @return array<int, string>
     */
    private function statuses(): array
    {
        return [
            InventoryDocument::STATUS_DRAFT,
            InventoryDocument::STATUS_READY,
            InventoryDocument::STATUS_DONE,
            InventoryDocument::STATUS_CANCELLED,
        ];
    }
}
