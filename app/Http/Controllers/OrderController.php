<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Refund;
use App\Models\RefundItem;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Support\Quantity;
use App\Support\StockLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index()
    {
        return view('orders.index');
    }

    public function orders(Request $request)
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');
        $todayOnly = (string) $request->query('today', '') === '1';
        $from = (string) $request->query('from', '');
        $to = (string) $request->query('to', '');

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

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
            $query->whereDate('created_at', '>=', $from);
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $query->whereDate('created_at', '<=', $to);
        }

        $orders = $query->latest()->paginate(12)->withQueryString();

        $todayOrders = Sale::whereDate('created_at', today())->get();
        $customersToday = $todayOrders->pluck('customer_name')->filter()->unique()->count();
        $salesToday = Quantity::round($todayOrders->sum('total') - $todayOrders->sum('refunded_total'));
        $refundedToday = Quantity::round($todayOrders->sum('refunded_total'));

        return response()->json([
            'summary' => [
                'customers_today' => $customersToday,
                'orders_today' => $todayOrders->count(),
                'sales_today' => $salesToday,
                'refunded_today' => $refundedToday,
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
                    'payment_method' => $sale->payment_method,
                    'items_count' => $sale->items->count(),
                    'items' => $sale->items->map(function (SaleItem $item) {
                        $product = $item->product;
                        $weightUnit = in_array(strtolower(trim((string) ($product?->unit_type ?? ''))), ['kg', 'kgs', 'kilo', 'kilos', 'kilogram', 'kilograms'], true);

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
                $unit = strtolower(trim((string) ($product?->unit_type ?? '')));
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

            $this->syncClosedRegisterSession($sale, $refundTotal);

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

    private function syncClosedRegisterSession(Sale $sale, float $refundAmount): void
    {
        $session = RegisterSession::query()
            ->where('status', 'closed')
            ->where('opened_at', '<=', $sale->created_at)
            ->where('closed_at', '>=', $sale->created_at)
            ->latest('id')
            ->first();

        if (! $session) {
            return;
        }

        $sessionSales = Sale::query()
            ->where('created_at', '>=', $session->opened_at)
            ->where('created_at', '<=', $session->closed_at)
            ->get();

        $session->total_sales = Quantity::round($sessionSales->sum('total') - $sessionSales->sum('refunded_total'));
        $session->order_count = $sessionSales->count();
        $session->counted_cash = Quantity::round((float) $session->counted_cash - $refundAmount);
        $session->expected_cash = Quantity::round(
            (float) $session->opening_cash + (float) $session->total_sales + (float) $session->cash_in_total - (float) $session->cash_out_total
        );
        $session->difference = Quantity::round((float) $session->counted_cash - (float) $session->expected_cash);
        $session->save();
    }
}