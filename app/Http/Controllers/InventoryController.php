<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use App\Support\Quantity;
use App\Support\SpreadsheetReader;
use App\Support\SpreadsheetWriter;
use App\Support\StockLedger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function index(Request $request)
    {
        [$query, $search, $sort] = $this->productQuery($request);

        $products = $query->paginate(10)->withQueryString();

        $summary = $this->inventorySummary();

        return view('inventory.index', compact(
            'products',
            'summary',
            'search',
            'sort'
        ));
    }

    public function list(Request $request)
    {
        [$query] = $this->productQuery($request);

        $products = $query->paginate(10)->withQueryString()->withPath(route('inventory.index'));
        $summary = $this->inventorySummary();

        return response()->json([
            'stats' => [
                'products' => $summary['products'],
                'units' => Quantity::format($summary['units']),
                'low_stock' => $summary['low_stock'],
                'out_of_stock' => $summary['out_of_stock'],
                'value' => '₱'.number_format((float) $summary['value'], 2),
            ],
            'rows' => view('inventory._rows', compact('products'))->render(),
            'pagination' => $products->hasPages() ? $products->render() : '',
            'products' => $this->productData($products),
        ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension());

        if (! in_array($extension, ['csv', 'txt', 'xlsx'], true)) {
            return response()->json([
                'message' => 'Upload a CSV, TXT, or XLSX file.',
            ], 422);
        }

        try {
            $rows = SpreadsheetReader::rows($file->getRealPath(), $extension);
        } catch (\Throwable $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
            ], 422);
        }

        if (count($rows) < 2) {
            return response()->json([
                'message' => 'The file does not contain any data rows.',
            ], 422);
        }

        $headerMap = $this->mapImportHeaders(array_shift($rows));

        if (! isset($headerMap['name'], $headerMap['internal'])) {
            return response()->json([
                'message' => 'Missing required columns: Item Name and Internal Reference.',
            ], 422);
        }

        $userId = $request->user()?->id;
        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $offset => $row) {
            $line = $offset + 2;

            if ($this->rowIsEmpty($row)) {
                continue;
            }

            try {
                $result = $this->importRow($row, $headerMap, $userId);

                if ($result === 'created') {
                    $created++;
                } else {
                    $updated++;
                }
            } catch (\Throwable $exception) {
                $skipped++;
                $errors[] = 'Row '.$line.': '.$exception->getMessage();
            }
        }

        $message = 'Import finished: '.$created.' added, '.$updated.' updated';
        $message .= $skipped > 0 ? ', '.$skipped.' skipped.' : '.';

        return response()->json([
            'message' => $message,
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
            'errors' => array_slice($errors, 0, 20),
        ]);
    }

    public function export()
    {
        $rows = [
            ['Item Name', 'Internal Reference', 'Sales Price', 'Cost', 'Quantity on Hand', 'Unit'],
        ];

        Product::query()->orderBy('id')->get()->each(function (Product $product) use (&$rows) {
            $rows[] = [
                $product->name,
                $product->internal_reference,
                (float) $product->price,
                (float) $product->cost,
                Quantity::round($product->stock),
                $product->unit_type,
            ];
        });

        $filename = 'inventory-export-'.now()->format('Y-m-d').'.xlsx';

        return response(SpreadsheetWriter::xlsx($rows), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function store(Request $request)
    {
        // Bulk create: items[0][name], items[0][unit_type], ...
        if ($request->has('items') && is_array($request->input('items'))) {
            return $this->storeBulk($request);
        }

        $data = $this->validateProduct($request);

        $product = Product::create($data);

        if ($product->stock > 0) {
            StockLedger::record(
                $product,
                0,
                (float) $product->stock,
                StockMovement::TYPE_INITIAL,
                'Opening stock',
                $request->user()?->id
            );
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Item added',
            'text' => $data['name'].' is now available in the POS.',
        ]);
    }

    private function storeBulk(Request $request)
    {
        $payload = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.name' => ['required', 'string', 'max:120'],
            'items.*.unit_type' => ['required', 'string', 'max:50'],
            'items.*.price' => ['required', 'numeric', 'min:0'],
            'items.*.cost' => ['nullable', 'numeric', 'min:0'],
            'items.*.stock' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'items.*.reorder_level' => ['required', 'integer', 'min:0'],
        ]);

        $created = 0;
        DB::transaction(function () use ($payload, $request, &$created) {
            foreach ($payload['items'] as $item) {
                $data = [
                    'name' => $item['name'],
                    'unit_type' => $item['unit_type'],
                    'price' => $item['price'],
                    'cost' => $item['cost'] ?? 0,
                    'stock' => $item['stock'],
                    'reorder_level' => $item['reorder_level'],
                    'category' => 'General',
                    'is_active' => true,
                ];
                $product = Product::create($data);
                if ($product->stock > 0) {
                    StockLedger::record(
                        $product,
                        0,
                        (float) $product->stock,
                        StockMovement::TYPE_INITIAL,
                        'Opening stock',
                        $request->user()?->id
                    );
                }
                $created++;
            }
        });

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Items added',
            'text' => $created.' item(s) added to inventory.',
        ]);
    }

    public function update(Request $request, Product $product)
    {
        $data = $this->validateProduct($request, $product);
        $before = Quantity::round($product->stock);

        $product->update($data);

        if (Quantity::round($product->stock) !== $before) {
            StockLedger::record(
                $product,
                $before,
                Quantity::round($product->stock),
                StockMovement::TYPE_ADJUSTMENT,
                'Product edit',
                $request->user()?->id,
                'Stock changed while editing the product.'
            );
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Item updated',
            'text' => $product->name.' has been saved.',
        ]);
    }

    public function restock(Request $request, Product $product)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000', 'decimal:0,2'],
            'price' => ['required', 'numeric', 'min:0'],
        ]);

        if (round((float) $data['price'], 2) !== round((float) $product->price, 2)) {
            throw ValidationException::withMessages([
                'price' => 'Price does not match this item.',
            ]);
        }

        $amount = Quantity::round($data['amount']);
        $before = Quantity::round($product->stock);
        $after = Quantity::round($before + $amount);
        $product->increment('stock', $amount);

        StockLedger::record(
            $product,
            $before,
            $after,
            StockMovement::TYPE_RESTOCK,
            'Manual restock',
            $request->user()?->id
        );

        return response()->json([
            'message' => Quantity::format($amount).' units added to '.$product->name.'.',
            'stock' => $after,
        ]);
    }

    public function destroy(Product $product)
    {
        $name = $product->name;
        $product->delete();

        if (request()->expectsJson()) {
            return response()->json(['message' => $name.' was deleted from inventory.']);
        }

        return back()->with('swal', [
            'icon' => 'success',
            'title' => 'Item removed',
            'text' => $name.' was deleted from inventory.',
        ]);
    }

    /**
     * @return array{0: Builder, 1: string, 2: string}
     */
    private function productQuery(Request $request): array
    {
        $search = trim((string) $request->query('q', ''));
        $terms = preg_split('/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $sort = (string) $request->query('sort', 'reference');

        $query = Product::query();
        foreach ($terms as $term) {
            $query->search($term);
        }

        $query = match ($sort) {
            'low_stock' => $query->orderByRaw('CASE WHEN stock <= reorder_level THEN 0 ELSE 1 END')->orderBy('stock')->orderBy('id'),
            'out_of_stock' => $query->orderByRaw('CASE WHEN stock = 0 THEN 0 ELSE 1 END')->orderBy('stock')->orderBy('id'),
            'stock_asc' => $query->orderBy('stock')->orderBy('id'),
            'stock_desc' => $query->orderByDesc('stock')->orderBy('id'),
            'name_asc' => $query->orderBy('name')->orderBy('id'),
            'name_desc' => $query->orderByDesc('name')->orderBy('id'),
            'price_asc' => $query->orderBy('price')->orderBy('id'),
            'price_desc' => $query->orderByDesc('price')->orderBy('id'),
            default => $query->orderBy('id'),
        };

        return [$query, $search, $sort];
    }

    /**
     * @return array<string, mixed>
     */
    private function inventorySummary(): array
    {
        return [
            'products' => Product::count(),
            'units' => Quantity::round(Product::sum('stock')),
            'low_stock' => Product::active()->lowStock()->count(),
            'out_of_stock' => Product::where('stock', 0)->count(),
            'value' => Product::active()->get()->sum('stock_value'),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function productData(LengthAwarePaginator $products): array
    {
        return $products->getCollection()->map(function (Product $product) {
            return [
                'id' => $product->id,
                'name' => $product->name,
                'internal_reference' => $product->internal_reference,
                'category' => $product->category,
                'unit_type' => $product->unit_type,
                'price' => (float) $product->price,
                'cost' => (float) $product->cost,
                'stock' => Quantity::round($product->stock),
                'reorder_level' => (int) $product->reorder_level,
                'is_active' => (bool) $product->is_active,
            ];
        })->values()->all();
    }

    /**
     * @param  array<int, string>  $header
     * @return array<string, int>
     */
    private function mapImportHeaders(array $header): array
    {
        $aliases = [
            'name' => ['name', 'item', 'itemname', 'product', 'productname', 'description'],
            'internal' => ['internal', 'internalreference', 'internalref', 'reference', 'ref', 'sku', 'code', 'itemcode'],
            'price' => ['salesprice', 'price', 'sellingprice', 'saleprice', 'unitprice'],
            'cost' => ['cost', 'purchasecost', 'buyprice', 'capital'],
            'stock' => ['quantityonhand', 'quantity', 'qty', 'stock', 'onhand', 'qoh', 'quantityavailable'],
            'unit' => ['unit', 'unittype', 'unitmeasure', 'uom', 'measure', 'unitofmeasure'],
        ];

        $normalized = [];
        foreach ($header as $index => $value) {
            $key = preg_replace('/[^a-z0-9]/', '', strtolower(trim((string) $value)));
            if ($key !== '') {
                $normalized[$key] = $index;
            }
        }

        $map = [];
        foreach ($aliases as $field => $names) {
            foreach ($names as $name) {
                if (array_key_exists($name, $normalized)) {
                    $map[$field] = $normalized[$name];
                    break;
                }
            }
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $row
     */
    private function rowIsEmpty(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<int, string>  $row
     * @param  array<string, int>  $map
     */
    private function importRow(array $row, array $map, ?int $userId): string
    {
        $name = $this->rowValue($row, $map, 'name');
        $internal = $this->rowValue($row, $map, 'internal');

        if ($name === '') {
            throw new \RuntimeException('Item name is required.');
        }

        if ($internal === '') {
            throw new \RuntimeException('Internal reference is required.');
        }

        $price = $this->parseNumber($this->rowValue($row, $map, 'price'), 'sales price');
        $cost = $this->parseNumber($this->rowValue($row, $map, 'cost'), 'cost');
        $stock = $this->parseNumber($this->rowValue($row, $map, 'stock'), 'quantity on hand');
        $unit = $this->rowValue($row, $map, 'unit') ?: 'pcs';

        return DB::transaction(function () use ($name, $internal, $price, $cost, $stock, $unit, $userId) {
            $product = $this->findByInternalReference($internal);

            if ($product) {
                $before = Quantity::round($product->stock);

                $product->fill([
                    'name' => $name,
                    'internal_reference' => $internal,
                    'price' => $price,
                    'cost' => $cost,
                    'stock' => $stock,
                    'unit_type' => $unit,
                ]);
                $product->save();

                $after = Quantity::round($product->stock);

                if ($after !== $before) {
                    StockLedger::record($product, $before, $after, StockMovement::TYPE_ADJUSTMENT, 'Bulk import', $userId, 'Stock updated by import.');
                }

                return 'updated';
            }

            $product = Product::create([
                'name' => $name,
                'internal_reference' => $internal,
                'category' => 'General',
                'price' => $price,
                'cost' => $cost,
                'stock' => $stock,
                'unit_type' => $unit,
                'reorder_level' => 5,
                'is_active' => true,
            ]);

            if (Quantity::round($product->stock) > 0) {
                StockLedger::record($product, 0, Quantity::round($product->stock), StockMovement::TYPE_INITIAL, 'Bulk import', $userId, 'Opening stock from import.');
            }

            return 'created';
        });
    }

    private function findByInternalReference(string $internal): ?Product
    {
        $product = Product::where('internal_reference', $internal)->first();

        if ($product) {
            return $product;
        }

        if (preg_match('/^Hi5Item0*(\d+)$/i', $internal, $matches)) {
            $byId = Product::find((int) $matches[1]);

            if ($byId && strcasecmp($byId->internal_reference, $internal) === 0) {
                return $byId;
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $row
     * @param  array<string, int>  $map
     */
    private function rowValue(array $row, array $map, string $field): string
    {
        $index = $map[$field] ?? null;

        if ($index === null) {
            return '';
        }

        return trim((string) ($row[$index] ?? ''));
    }

    private function parseNumber(string $value, string $label): float
    {
        $value = trim($value);

        if ($value === '') {
            return 0.0;
        }

        $value = str_replace([',', '₱', '?', ' '], '', $value);

        if (! is_numeric($value)) {
            throw new \RuntimeException(ucfirst($label).' must be a number.');
        }

        $number = (float) $value;

        if ($number < 0) {
            throw new \RuntimeException(ucfirst($label).' cannot be negative.');
        }

        return round($number, 2);
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['required', 'string', 'max:50'],
            'price' => ['required', 'numeric', 'min:0'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'stock' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'reorder_level' => ['required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['category'] = $product?->category ?? 'General';
        $data['cost'] = $data['cost'] ?? 0;
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
