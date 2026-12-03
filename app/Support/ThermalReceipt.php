<?php

namespace App\Support;

use App\Models\Sale;

class ThermalReceipt
{
    private const WIDTH = 32;

    public static function base64(Sale $sale): string
    {
        return base64_encode(self::escpos($sale));
    }

    public static function escpos(Sale $sale): string
    {
        $sale->loadMissing('items', 'cashier:id,name');

        $data = "\x1B\x40";
        $data .= "\x1B\x61\x01";
        $data .= "\x1B\x45\x01";
        $data .= self::center('HIFIVE HARDWARE');
        $data .= self::center('& CONSTRUCTION SUPPLIES');
        $data .= "\x1B\x45\x00\n";
        $data .= self::center('OFFICIAL RECEIPT');
        $data .= "\n";
        $data .= "\x1B\x61\x00";

        $data .= self::line('Invoice: '.$sale->invoice_number);
        $data .= self::line('Date: '.$sale->created_at->format('M d, Y h:i A'));
        $data .= self::line('Customer: '.($sale->customer_name ?: 'Walk-in Customer'));
        $data .= self::line('Cashier: '.($sale->cashier->name ?? '-'));
        $data .= self::line('Payment: '.ucfirst($sale->payment_method));

        if ($sale->note) {
            $data .= self::line('Note: '.$sale->note);
        }

        $data .= self::separator();

        foreach ($sale->items as $item) {
            $data .= self::line($item->product_name);
            $data .= self::row(
                '  '.Quantity::format($item->quantity).' x '.number_format((float) $item->unit_price, 2),
                number_format((float) $item->subtotal, 2)
            );
        }

        $data .= self::separator();
        $data .= self::row('Subtotal', 'PHP '.number_format((float) $sale->subtotal, 2));
        $data .= self::row('Discount', 'PHP '.number_format((float) $sale->discount, 2));
        $data .= "\x1B\x45\x01".self::row('TOTAL', 'PHP '.number_format((float) $sale->total, 2))."\x1B\x45\x00";
        $data .= self::row('Cash received', 'PHP '.number_format((float) $sale->cash_amount, 2));
        $data .= self::row('Change', 'PHP '.number_format((float) $sale->change_amount, 2));

        if ($sale->payment_method === 'gcash') {
            $data .= self::separator();
            $data .= self::row('GCash name', (string) (config('pos.gcash.name') ?: '-'));
            $data .= self::row('GCash no.', (string) (config('pos.gcash.number') ?: '-'));
        }

        $data .= self::separator();
        $data .= "\x1B\x61\x01";
        $data .= self::center('Thank you for shopping');
        $data .= self::center('with HIFIVE HARDWARE');
        $data .= self::center('& CONSTRUCTION SUPPLIES');
        $data .= self::center('This receipt is valid');
        $data .= self::center('for returns within 7 days.');
        $data .= "\x1B\x61\x00";
        $data .= "\n\n\n\n";

        return $data;
    }

    private static function line(string $text): string
    {
        return wordwrap(self::encode($text), self::WIDTH, "\n", true)."\n";
    }

    private static function center(string $text): string
    {
        $text = self::encode($text);
        $length = strlen($text);

        if ($length >= self::WIDTH) {
            return $text."\n";
        }

        return str_repeat(' ', intdiv(self::WIDTH - $length, 2)).$text."\n";
    }

    private static function row(string $left, string $right): string
    {
        $left = self::encode($left);
        $right = self::encode($right);
        $space = self::WIDTH - strlen($left) - strlen($right);

        if ($space < 1) {
            $left = substr($left, 0, max(1, self::WIDTH - strlen($right) - 1));
            $space = max(1, self::WIDTH - strlen($left) - strlen($right));
        }

        return $left.str_repeat(' ', $space).$right."\n";
    }

    private static function separator(): string
    {
        return str_repeat('-', self::WIDTH)."\n";
    }

    private static function encode(string $text): string
    {
        $converted = @iconv('UTF-8', 'CP437//TRANSLIT', $text);

        if ($converted !== false) {
            return $converted;
        }

        return preg_replace('/[^\x20-\x7E]/', '?', $text) ?? $text;
    }
}
