<?php

namespace App\Http\Controllers;

use App\Models\RegisterSession;
use App\Models\RegisterTransaction;
use App\Models\Sale;
use App\Support\Quantity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RegisterController extends Controller
{
    public function status()
    {
        $session = RegisterSession::where('status', 'open')->latest('id')->first();
        $previous = RegisterSession::where('status', 'closed')->latest('id')->first();
        $sessionSales = $session
            ? Sale::where('created_at', '>=', $session->opened_at)->get()
            : collect();

        return response()->json([
            'open' => (bool) $session,
            'session' => $session ? [
                'id' => $session->id,
                'opening_cash' => Quantity::round($session->opening_cash),
                'opened_at' => $session->opened_at?->format('M d, Y h:i A'),
                'cash_in_total' => Quantity::round($session->cash_in_total),
                'cash_out_total' => Quantity::round($session->cash_out_total),
                'total_sales' => Quantity::round($sessionSales->sum('total') - $sessionSales->sum('refunded_total')),
                'order_count' => $sessionSales->count(),
            ] : null,
            'previous_closing_cash' => $previous ? Quantity::round($previous->counted_cash) : 0,
        ]);
    }

    public function open(Request $request)
    {
        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'opening_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $session = DB::transaction(function () use ($request, $validated) {
            $existing = RegisterSession::where('status', 'open')->latest('id')->first();
            if ($existing) {
                return $existing;
            }

            return RegisterSession::create([
                'user_id' => $request->user()?->id,
                'status' => 'open',
                'opening_cash' => Quantity::round($validated['opening_cash']),
                'opening_note' => $validated['opening_note'] ?? null,
                'opened_at' => now(),
            ]);
        });

        return response()->json([
            'message' => 'Register opened.',
            'session' => [
                'id' => $session->id,
                'opening_cash' => Quantity::round($session->opening_cash),
            ],
        ], 201);
    }

    public function close(Request $request)
    {
        $validated = $request->validate([
            'session_id' => ['required', 'integer', 'exists:register_sessions,id'],
            'counted_cash' => ['required', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'closing_note' => ['nullable', 'string', 'max:1000'],
            'cash_in_total' => ['nullable', 'numeric', 'min:0'],
            'cash_out_total' => ['nullable', 'numeric', 'min:0'],
        ]);

        $session = RegisterSession::findOrFail($validated['session_id']);

        if ($session->status !== 'open') {
            return response()->json(['message' => 'This register session is already closed.'], 422);
        }

        $sessionSales = Sale::where('created_at', '>=', $session->opened_at)->get();

        $totalSales = Quantity::round($sessionSales->sum('total') - $sessionSales->sum('refunded_total'));
        $cashIn = Quantity::round($validated['cash_in_total'] ?? $session->cash_in_total);
        $cashOut = Quantity::round($validated['cash_out_total'] ?? $session->cash_out_total);
        $expected = Quantity::round($session->opening_cash + $totalSales + $cashIn - $cashOut);
        $counted = Quantity::round($validated['counted_cash']);
        $difference = Quantity::round($counted - $expected);

        $session->update([
            'status' => 'closed',
            'expected_cash' => $expected,
            'counted_cash' => $counted,
            'difference' => $difference,
            'cash_in_total' => $cashIn,
            'cash_out_total' => $cashOut,
            'total_sales' => $totalSales,
            'order_count' => $sessionSales->count(),
            'closing_note' => $validated['closing_note'] ?? null,
            'closed_at' => now(),
        ]);

        return response()->json([
            'message' => 'Register closed.',
            'expected_cash' => $expected,
            'difference' => $difference,
            'session_id' => $session->id,
        ], 201);
    }

}
