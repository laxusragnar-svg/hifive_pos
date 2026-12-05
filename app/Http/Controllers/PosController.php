<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Refund;
use App\Models\RefundItem;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\ChartData;
use App\Support\Quantity;
use App\Support\StockLedger;
use App\Support\ThermalReceipt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('product_q', ''));

        $products = Product::active()->orderBy('id')->paginate(10, ['*'], 'product_page')->withQueryString();
        $allProducts = Product::active()->orderBy('id')->get();

        $openSession = RegisterSession::where('status', 'open')->latest('id')->first();
        $previousSession = RegisterSession::where('status', 'closed')->latest('id')->first();

        $todaySalesQuery = Sale::whereDate('created_at', today());
        if ($openSession) {
            $todaySalesQuery = Sale::where('created_at', '>=', $openSession->opened_at);
        }

        $soldTotal = Quantity::round($todaySalesQuery->sum('total') - $todaySalesQuery->sum('refunded_total'));
        $soldOrders = $todaySalesQuery->count();
        $openingBalance = $openSession
            ? Quantity::round($openSession->opening_cash)
            : ($previousSession ? Quantity::round($previousSession->counted_cash) : 0);

        $trend = ChartData::posSalesByDay(Sale::query(), 7);
        $trendLabels = array_column($trend, 'label');
        $trendValues = array_column($trend, 'value');

        $registerActivity = ChartData::registerBalanceByDay(7);

        return view('pos.index', [
            'products' => $products,
            'allProducts' => $allProducts,
            'search' => $search,
            'gcashAccount' => [
                'name' => config('pos.gcash.name'),
                'number' => config('pos.gcash.number'),
            ],
            'gcashQr' => config('pos.gcash.qr'),
            'posRegister' => [
                'open' => (bool) $openSession,
                'date' => now()->format('M d'),
                'opening_balance' => $openingBalance,
                'sold_total' => $soldTotal,
                'sold_orders' => $soldOrders,
                'trend_labels' => $trendLabels,
                'trend_values' => $trendValues,
                'register_labels' => $registerActivity['labels'],
                'register_opening' => $registerActivity['opening'],
                'register_closing' => $registerActivity['closing'],
            ],
        ]);
    }

    public function productsFeed()
    {
        return response()->json(
            Product::active()->orderBy('id')->get()
                ->map(fn (Product $product) => $this->productPayload($product))
                ->values()
        );
    }

    public function checkout(Request $request)
    {
        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999', 'decimal:0,2'],
            'customer_name' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'payment_method' => ['required', 'in:cash,gcash,card'],
            'cash_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $lines = [];
        foreach ($validated['items'] as $item) {
            $id = (int) $item['id'];
            $quantity = Quantity::round($item['quantity']);

            if (isset($lines[$id])) {
                $lines[$id]['quantity'] = Quantity::round($lines[$id]['quantity'] + $quantity);
            } else {
                $lines[$id] = ['id' => $id, 'quantity' => $quantity];
            }
        }

        $subtotal = 0;
        $sale = DB::transaction(function () use ($request, $lines, $validated, &$subtotal) {
            $products = Product::whereIn('id', array_keys($lines))->lockForUpdate()->get()->keyBy('id');
            $prepared = [];

            foreach ($lines as $line) {
                $product = $products->get($line['id']);

                if (! $product || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        'items' => 'One of the selected items is no longer available.',
                    ]);
                }

                $unit = strtolower(trim((string) $product->unit_type));
                $weightUnit = in_array($unit, ['kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms'], true);
                if (! $weightUnit && abs($line['quantity'] - round($line['quantity'], 0)) > 0.000001) {
                    throw ValidationException::withMessages([
                        'items' => $product->name.' must be sold in whole units.',
                    ]);
                }

                if (Quantity::round($product->stock) < $line['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => $product->name.' has only '.Quantity::format($product->stock).' in stock.',
                    ]);
                }

                $lineSubtotal = round((float) $product->price * $line['quantity'], 2);
                $subtotal += $lineSubtotal;
                $prepared[] = [
                    'product' => $product,
                    'quantity' => $line['quantity'],
                    'subtotal' => $lineSubtotal,
                ];
            }

            $discount = round((float) ($validated['discount'] ?? 0), 2);
            $discount = min($discount, $subtotal);
            $total = round($subtotal - $discount, 2);
            $method = $validated['payment_method'];
            $cash = $method === 'cash'
                ? round((float) ($validated['cash_amount'] ?? 0), 2)
                : $total;

            if ($cash < $total) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'Cash amount is not enough for this sale.',
                ]);
            }

            $today = now();
            $sequence = Sale::whereDate('created_at', $today->toDateString())->count() + 1;
            $invoice = 'INV-'.$today->format('Ymd').'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);

            $sale = Sale::create([
                'invoice_number' => $invoice,
                'user_id' => $request->user()->id,
                'customer_name' => $validated['customer_name'] ?? 'Walk-in Customer',
                'note' => $validated['note'] ?? null,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'cash_amount' => $cash,
                'change_amount' => round($cash - $total, 2),
                'payment_method' => $method,
            ]);

            foreach ($prepared as $line) {
                SaleItem::create([
                    'sale_id' => $sale->id,
                    'product_id' => $line['product']->id,
                    'product_name' => $line['product']->name,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['product']->price,
                    'subtotal' => $line['subtotal'],
                ]);

                Product::whereKey($line['product']->id)->decrement('stock', $line['quantity']);

                $before = Quantity::round($line['product']->stock);
                StockLedger::record(
                    $line['product'],
                    $before,
                    Quantity::round($before - $line['quantity']),
                    StockMovement::TYPE_SALE,
                    $sale->invoice_number,
                    $request->user()?->id
                );
            }

            return $sale;
        });

        return response()->json([
            'message' => 'Sale completed and inventory updated.',
            'sale' => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'customer_name' => $sale->customer_name,
                'note' => $sale->note,
                'total' => $sale->total,
                'payment_method' => $sale->payment_method,
                'cash_amount' => $sale->cash_amount,
                'change_amount' => $sale->change_amount,
                'rawbt' => ThermalReceipt::base64($sale),
                'items' => $sale->items->map(fn (SaleItem $item) => [
                    'name' => $item->product_name,
                    'quantity' => $item->quantity,
                    'subtotal' => $item->subtotal,
                ]),
            ],
        ], 201);
    }

    public function orders(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $todayOnly = (string) $request->query('today', '') === '1';

        $query = Sale::with(['items.product', 'cashier:id,name']);

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($query) use ($like) {
                $query->whereRaw('LOWER(invoice_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(customer_name) LIKE ?', [$like]);
            });
        }

        if (in_array($status, ['paid', 'partially_refunded', 'refunded'], true)) {
            $query->where('status', $status);
        }

        if ($todayOnly) {
            $query->whereDate('created_at', today());
        }

        $orders = $query->latest()->paginate(12)->withQueryString();

        $todayOrders = Sale::whereDate('created_at', today())->get();
        $customersToday = $todayOrders->pluck('customer_name')->filter()->unique()->count();
        $salesToday = Quantity::round($todayOrders->sum('total') - $todayOrders->sum('refunded_total'));

        return response()->json([
            'summary' => [
                'customers_today' => $customersToday,
                'orders_today' => $todayOrders->count(),
                'sales_today' => $salesToday,
            ],
            'orders' => $orders->getCollection()->map(function (Sale $sale) {
                return [
                    'id' => $sale->id,
                    'invoice_number' => $sale->invoice_number,
                    'customer_name' => $sale->customer_name,
                    'created_at' => $sale->created_at?->format('M d, Y h:i A'),
                    'total' => Quantity::round($sale->total),
                    'refunded_total' => Quantity::round($sale->refunded_total),
                    'status' => $sale->status,
                    'status_label' => $sale->status_label,
                    'status_tone' => $sale->status_tone,
                    'items' => $sale->items->map(function (SaleItem $item) {
                        $product = $item->product;
                        $weightUnit = in_array(strtolower(trim((string) $item->product?->unit_type)), ['kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms'], true);

                        return [
                            'id' => $item->id,
                            'product_id' => $item->product_id,
                            'product_name' => $item->product_name,
                            'unit_type' => $product?->unit_type ?: '',
                            'is_weight' => $weightUnit,
                            'quantity' => Quantity::round($item->quantity),
                            'refunded_quantity' => Quantity::round($item->refunded_quantity),
                            'refundable_quantity' => Quantity::round($item->refundable_quantity),
                            'unit_price' => Quantity::round($item->unit_price),
                            'subtotal' => Quantity::round($item->subtotal),
                        ];
                    })->values(),
                ];
            })->values(),
            'pagination' => [
                'current_page' => $orders->currentPage(),
                'last_page' => $orders->lastPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    public function refund(Request $request)
    {
        $validated = $request->validate([
            'sale_id' => ['required', 'integer', 'exists:sales,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer', 'exists:sale_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01', 'max:999', 'decimal:0,2'],
        ]);

        $result = DB::transaction(function () use ($request, $validated) {
            $sale = Sale::with('items.product')->findOrFail($validated['sale_id']);
            $refund = Refund::create([
                'sale_id' => $sale->id,
                'user_id' => $request->user()?->id,
                'total' => 0,
            ]);

            $refundTotal = 0;

            foreach ($validated['items'] as $item) {
                $saleItem = $sale->items->firstWhere('id', (int) $item['sale_item_id']);

                if (! $saleItem) {
                    throw ValidationException::withMessages([
                        'items' => 'One of the selected order items no longer exists.',
                    ]);
                }

                $product = Product::whereKey($saleItem->product_id)->lockForUpdate()->first();
                $unit = strtolower(trim((string) ($product?->unit_type ?? $saleItem->product?->unit_type ?? '')));
                $weightUnit = in_array($unit, ['kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms'], true);
                $quantity = Quantity::round($item['quantity']);

                if (! $weightUnit && abs($quantity - round($quantity)) > 0.000001) {
                    throw ValidationException::withMessages([
                        'items' => $saleItem->product_name.' must be refunded in whole units.',
                    ]);
                }

                if ($quantity > Quantity::round($saleItem->refundable_quantity) + 0.000001) {
                    throw ValidationException::withMessages([
                        'items' => $saleItem->product_name.' has only '.Quantity::format($saleItem->refundable_quantity).' refundable.',
                    ]);
                }

                if ($product) {
                    $before = Quantity::round($product->stock);
                    $after = Quantity::round($before + $quantity);
                    $product->stock = $after;
                    $product->save();

                    StockLedger::record(
                        $product,
                        $before,
                        $after,
                        StockMovement::TYPE_REFUND,
                        $sale->invoice_number,
                        $request->user()?->id,
                        'Refund for '.$sale->invoice_number
                    );
                }

                $saleItem->refunded_quantity = Quantity::round($saleItem->refunded_quantity + $quantity);
                $saleItem->save();

                $lineTotal = Quantity::round($saleItem->unit_price * $quantity);
                $refundTotal = Quantity::round($refundTotal + $lineTotal);

                RefundItem::create([
                    'refund_id' => $refund->id,
                    'sale_item_id' => $saleItem->id,
                    'product_id' => $saleItem->product_id,
                    'quantity' => $quantity,
                ]);
            }

            $refund->total = $refundTotal;
            $refund->save();

            $sale->refunded_total = Quantity::round($sale->refunded_total + $refundTotal);

            $total = Quantity::round($sale->total);
            if ($sale->refunded_total >= $total - 0.000001) {
                $sale->status = 'refunded';
            } elseif ($sale->refunded_total > 0) {
                $sale->status = 'partially_refunded';
            }

            $sale->save();

            return [
                'sale' => $sale,
                'refund_total' => $refundTotal,
            ];
        });

        return response()->json([
            'message' => 'Refund processed successfully.',
            'refund_total' => $result['refund_total'],
            'status' => $result['sale']->status,
            'status_label' => $result['sale']->status_label,
        ], 201);
    }

    private function productPayload(Product $product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'internal_reference' => $product->internal_reference,
            'unit_type' => $product->unit_type,
            'price' => (float) $product->price,
            'cost' => (float) $product->cost,
            'stock' => Quantity::round($product->stock),
        ];
    }
}
