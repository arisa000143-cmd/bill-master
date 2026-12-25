<?php

declare(strict_types=1);

namespace BillMaster\Services;

final class PdfService
{
    /**
     * Generates a valid, self-contained PDF 1.4 document for an invoice.
     */
    public static function generateInvoicePdf(array $business, array $customer, array $invoice, array $items): string
    {
        $lines = [];
        $lines[] = ['text' => 'BILL MASTER - TAX INVOICE', 'size' => 15, 'bold' => true];
        $lines[] = ['text' => strtoupper((string) ($business['name'] ?? 'Business')), 'size' => 13, 'bold' => true];
        if (!empty($business['address'])) {
            $lines[] = ['text' => 'Address: ' . $business['address'], 'size' => 9, 'bold' => false];
        }
        $bizContact = [];
        if (!empty($business['phone'])) {
            $bizContact[] = 'Ph: ' . $business['phone'];
        }
        if (!empty($business['email'])) {
            $bizContact[] = 'Email: ' . $business['email'];
        }
        if (!empty($business['gstin'])) {
            $bizContact[] = 'GSTIN: ' . $business['gstin'];
        }
        if ($bizContact !== []) {
            $lines[] = ['text' => implode(' | ', $bizContact), 'size' => 9, 'bold' => false];
        }

        $lines[] = ['text' => str_repeat('-', 84), 'size' => 9, 'bold' => false];
        $lines[] = [
            'text' => sprintf(
                'Invoice #: %s   |   Type: %s   |   Date: %s   |   Due: %s',
                $invoice['invoice_number'],
                strtoupper(str_replace('_', ' ', (string) $invoice['invoice_type'])),
                $invoice['invoice_date'],
                $invoice['due_date'] ?? 'N/A'
            ),
            'size' => 9,
            'bold' => true,
        ];
        $lines[] = [
            'text' => 'Bill To: ' . ($customer['name'] ?? 'Customer')
                . (!empty($customer['phone']) ? ' (' . $customer['phone'] . ')' : '')
                . (!empty($customer['gstin']) ? ' | GSTIN: ' . $customer['gstin'] : ''),
            'size' => 9,
            'bold' => false,
        ];
        if (!empty($customer['address'])) {
            $lines[] = ['text' => 'Customer Address: ' . $customer['address'], 'size' => 9, 'bold' => false];
        }

        $lines[] = ['text' => str_repeat('-', 84), 'size' => 9, 'bold' => false];
        $lines[] = [
            'text' => sprintf('%-28s %8s %10s %8s %10s %12s', 'Item', 'Qty', 'Rate', 'GST%', 'Tax', 'Total'),
            'size' => 9,
            'bold' => true,
        ];
        $lines[] = ['text' => str_repeat('-', 84), 'size' => 9, 'bold' => false];

        foreach ($items as $item) {
            $tax = (float) $item['cgst_amount'] + (float) $item['sgst_amount'] + (float) $item['igst_amount'];
            $name = mb_substr((string) $item['item_name'], 0, 27);
            $lines[] = [
                'text' => sprintf(
                    '%-28s %8.2f %10.2f %7.1f%% %10.2f %12.2f',
                    $name,
                    (float) $item['quantity'],
                    (float) $item['rate'],
                    (float) $item['gst_rate'],
                    $tax,
                    (float) $item['line_total']
                ),
                'size' => 9,
                'bold' => false,
            ];
        }

        $lines[] = ['text' => str_repeat('-', 84), 'size' => 9, 'bold' => false];
        $currency = $business['currency'] ?? 'INR';
        $lines[] = ['text' => sprintf('Subtotal: %s %.2f', $currency, (float) $invoice['subtotal']), 'size' => 9, 'bold' => false];
        if ((float) $invoice['discount_amount'] > 0) {
            $lines[] = ['text' => sprintf('Discount: -%s %.2f', $currency, (float) $invoice['discount_amount']), 'size' => 9, 'bold' => false];
        }
        if ((float) $invoice['cgst_amount'] > 0 || (float) $invoice['sgst_amount'] > 0) {
            $lines[] = ['text' => sprintf('CGST: %s %.2f   |   SGST: %s %.2f', $currency, (float) $invoice['cgst_amount'], $currency, (float) $invoice['sgst_amount']), 'size' => 9, 'bold' => false];
        }
        if ((float) $invoice['igst_amount'] > 0) {
            $lines[] = ['text' => sprintf('IGST: %s %.2f', $currency, (float) $invoice['igst_amount']), 'size' => 9, 'bold' => false];
        }
        $lines[] = ['text' => sprintf('GRAND TOTAL: %s %.2f', $currency, (float) $invoice['grand_total']), 'size' => 11, 'bold' => true];
        $lines[] = ['text' => sprintf('Amount Paid: %s %.2f   |   Balance Due: %s %.2f   |   Status: %s', $currency, (float) $invoice['amount_paid'], $currency, (float) $invoice['balance_due'], strtoupper((string) $invoice['payment_status'])), 'size' => 9, 'bold' => true];

        if (!empty($invoice['terms'])) {
            $lines[] = ['text' => str_repeat('-', 84), 'size' => 9, 'bold' => false];
            $lines[] = ['text' => 'Terms: ' . $invoice['terms'], 'size' => 8, 'bold' => false];
        }
        $lines[] = ['text' => '', 'size' => 8, 'bold' => false];
        $lines[] = ['text' => 'Authorised Signatory for ' . ($business['name'] ?? 'BILL MASTER') . '                    ____________________', 'size' => 9, 'bold' => true];
        $lines[] = ['text' => 'Generated by BILL MASTER - Smart Billing. Simple Business.', 'size' => 8, 'bold' => false];

        return self::renderTextPdf($lines);
    }

    /**
     * @param list<array{text:string, size:int, bold:bool}> $lines
     */
    private static function renderTextPdf(array $lines): string
    {
        $contentStream = "BT\n";
        $y = 800;
        foreach ($lines as $line) {
            if ($y < 40) {
                break;
            }
            $font = $line['bold'] ? '/F2' : '/F1';
            $size = $line['size'];
            $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::asciiSafe($line['text']));
            $contentStream .= sprintf("%s %d Tf\n1 0 0 1 40 %d Tm\n(%s) Tj\n", $font, $size, $y, $escaped);
            $y -= ($size + 6);
        }
        $contentStream .= "ET\n";

        $objects = [];
        $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $objects[] = "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> >>\nendobj\n";
        $objects[] = "4 0 obj\n<< /Length " . strlen($contentStream) . " >>\nstream\n" . $contentStream . "endstream\nendobj\n";
        $objects[] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>\nendobj\n";
        $objects[] = "6 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold >>\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private static function asciiSafe(string $text): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        return $converted !== false ? $converted : preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    }

    public static function generatePrintHtml(array $business, array $customer, array $invoice, array $items, string $mode = 'a4'): string
    {
        $isThermal = strtolower($mode) === 'thermal';
        $width = $isThermal ? '80mm' : '210mm';
        $currency = htmlspecialchars((string) ($business['currency'] ?? 'INR'), ENT_QUOTES, 'UTF-8');
        $bizName = htmlspecialchars((string) ($business['name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $custName = htmlspecialchars((string) ($customer['name'] ?? ''), ENT_QUOTES, 'UTF-8');
        $invNum = htmlspecialchars((string) $invoice['invoice_number'], ENT_QUOTES, 'UTF-8');

        $rowsHtml = '';
        foreach ($items as $item) {
            $itemName = htmlspecialchars((string) $item['item_name'], ENT_QUOTES, 'UTF-8');
            $tax = (float) $item['cgst_amount'] + (float) $item['sgst_amount'] + (float) $item['igst_amount'];
            $rowsHtml .= sprintf(
                '<tr><td>%s</td><td>%.2f</td><td>%.2f</td><td>%.1f%%</td><td>%.2f</td><td>%.2f</td></tr>',
                $itemName,
                (float) $item['quantity'],
                (float) $item['rate'],
                (float) $item['gst_rate'],
                $tax,
                (float) $item['line_total']
            );
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{$invNum} - {$bizName}</title>
<style>
  body { font-family: system-ui, sans-serif; margin: 0; padding: 16px; color: #111; }
  .sheet { width: {$width}; max-width: 100%; margin: 0 auto; border: 1px solid #ddd; padding: 16px; box-sizing: border-box; }
  h1 { margin: 0 0 4px; font-size: 18px; }
  table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 12px; }
  th, td { border-bottom: 1px solid #e5e7eb; padding: 6px 4px; text-align: left; }
  .totals { margin-top: 12px; text-align: right; font-size: 13px; }
  .sig { margin-top: 28px; text-align: right; font-size: 12px; }
  @media print { .no-print { display: none; } .sheet { border: none; } }
</style>
</head>
<body>
<div class="sheet">
  <button class="no-print" onclick="window.print()">Print ({$mode})</button>
  <h1>{$bizName}</h1>
  <div>Invoice #: <strong>{$invNum}</strong> | Date: {$invoice['invoice_date']}</div>
  <div>Bill To: <strong>{$custName}</strong></div>
  <table>
    <thead><tr><th>Item</th><th>Qty</th><th>Rate</th><th>GST</th><th>Tax</th><th>Total</th></tr></thead>
    <tbody>{$rowsHtml}</tbody>
  </table>
  <div class="totals">
    <div>Subtotal: {$currency} {$invoice['subtotal']}</div>
    <div>Tax: {$currency} {$invoice['total_tax']}</div>
    <div><strong>Grand Total: {$currency} {$invoice['grand_total']}</strong></div>
    <div>Paid: {$currency} {$invoice['amount_paid']} | Balance: {$currency} {$invoice['balance_due']}</div>
  </div>
  <div class="sig">Authorised Signatory for {$bizName}</div>
</div>
</body>
</html>
HTML;
    }

    public static function generatePaymentReceiptHtml(array $business, array $payment, string $partyName): string
    {
        $bizName = htmlspecialchars((string) ($business['name'] ?? 'BILL MASTER'), ENT_QUOTES, 'UTF-8');
        $party = htmlspecialchars($partyName, ENT_QUOTES, 'UTF-8');
        $receiptNo = 'PAY-' . str_pad((string) $payment['id'], 5, '0', STR_PAD_LEFT);
        $currency = htmlspecialchars((string) ($business['currency'] ?? 'INR'), ENT_QUOTES, 'UTF-8');
        $method = htmlspecialchars(strtoupper((string) $payment['payment_method']), ENT_QUOTES, 'UTF-8');
        $ref = htmlspecialchars((string) ($payment['reference_number'] ?? '-'), ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Payment Receipt {$receiptNo}</title>
<style>
  body { font-family: system-ui, sans-serif; padding: 24px; color: #111; }
  .card { max-width: 480px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 12px; padding: 20px; }
  h2 { margin: 0 0 6px; }
  .row { display: flex; justify-content: space-between; padding: 6px 0; border-bottom: 1px solid #f1f5f9; }
  @media print { .no-print { display: none; } }
</style>
</head>
<body>
<div class="card">
  <button class="no-print" onclick="window.print()">Print Receipt</button>
  <h2>{$bizName}</h2>
  <p>Payment Receipt: <strong>{$receiptNo}</strong></p>
  <div class="row"><span>Received From</span><strong>{$party}</strong></div>
  <div class="row"><span>Date</span><span>{$payment['payment_date']}</span></div>
  <div class="row"><span>Method</span><span>{$method}</span></div>
  <div class="row"><span>Reference</span><span>{$ref}</span></div>
  <div class="row"><span>Amount</span><strong>{$currency} {$payment['amount']}</strong></div>
  <p style="font-size:12px;color:#64748b;margin-top:16px;">Generated by BILL MASTER — Smart Billing. Simple Business.</p>
</div>
</body>
</html>
HTML;
    }
}
