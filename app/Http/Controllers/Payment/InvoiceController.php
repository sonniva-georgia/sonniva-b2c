<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Concerns\PlacesOrdersForCustomers;
use App\Http\Controllers\Controller;
use App\Jobs\SendOrderEmailJob;
use App\Jobs\SendOrderToBCJob;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Services\Payments\OrderCalculatorService;
use App\Services\PDFGeneratorService;
use App\Services\SmsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class InvoiceController extends Controller
{
    use PlacesOrdersForCustomers;

    public function __construct(
        protected PDFGeneratorService $pdfService,
        protected OrderCalculatorService $calculatorService,
        protected SmsService $smsService,
    ) {}

    public function initiateInvoice(Request $request): RedirectResponse
    {
        try {
            $result = $this->createOrder($request, 'pending', 'invoice');
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['message' => $e->getMessage()]);
        }

        $this->generatePDF($result['order']->load('items.item', 'user', 'services.service'), $result['invoiceNo'], $result['payment']);

        return to_route('payment.invoice.success', ['invoice' => $result['invoiceNo']]);
    }

    public function initiateLimit(Request $request): RedirectResponse
    {
        try {
            $result = $this->createOrder($request, 'limit', 'limit');
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['message' => $e->getMessage()]);
        }

        return to_route('payment.limit.success', ['invoice' => $result['invoiceNo']]);
    }

    public function initiateCash(Request $request): RedirectResponse
    {
        $buyer = $this->resolveOrderBuyer($request);

        if (! $buyer->allow_cash_payment) {
            return back()->withErrors(['message' => __('Cash payment is not available for your account.')]);
        }

        try {
            $result = $this->createOrder($request, 'paid', 'cash');
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['message' => $e->getMessage()]);
        }

        SendOrderEmailJob::dispatch($result['order']->id, $result['payment']->id, $result['invoiceNo'], $result['buyer']);
        SendOrderToBCJob::dispatch($result['order']);

        return to_route('payment.success', ['provider' => 'cash']);
    }

    private function createOrder(Request $request, string $status, string $provider): array
    {
        $actingUser = $request->user();
        $buyer = $this->resolveOrderBuyer($request);
        $placedById = $buyer->is($actingUser) ? null : $actingUser->id;
        $services = $this->resolveOrderServices($request);
        $deliveryCostOverride = $this->resolveDeliveryCostOverride($request);

        $calc = $this->calculatorService->calculate(
            $request->cart_ids,
            $request->delivery_type,
            $actingUser->id,
            $request->delivery_price_type,
            $request->city,
            $buyer->id,
            $services,
            $deliveryCostOverride,
            liveStock: true,
        );

        do {
            $invoiceNo = 'S'.random_int(100000, 999999);
        } while (Order::where('invoice_no', $invoiceNo)->exists());

        session()->put('invoice_no', $invoiceNo);

        Order::where('user_id', $buyer->id)
            ->where('status', 'awaiting_payment')
            ->whereDoesntHave('payment', fn ($q) => $q->where('status', 'completed'))
            ->delete();

        $order = $payment = null;

        DB::transaction(function () use ($request, $calc, $invoiceNo, $status, $provider, $buyer, $placedById, &$order, &$payment) {
            $orderData = [
                'user_id' => $buyer->id,
                'placed_by_id' => $placedById,
                'invoice_no' => $invoiceNo,
                'status' => $status,
                'delivery_type' => $request->delivery_type,
                'delivery_cost' => $calc['delivery_cost'],
                'city' => $request->city,
                'branch' => $request->branch,
                'address' => $request->address,
                'apartment_number' => $request->apartment_number,
                'comment' => $request->comment,
                'subtotal' => $calc['subtotal'],
                'wholesale_discount' => $calc['wholesale_discount'],
                'total' => $calc['total'],
            ];

            $orderData[in_array($provider, ['limit', 'cash']) ? 'approved_at' : 'invoiced_at'] = now();

            $order = Order::create($orderData);

            foreach ($calc['items'] as $item) {
                OrderItem::create([
                    'order_id' => $order->id,
                    'item_id' => $item['item_id'],
                    'quantity' => $item['quantity'],
                    'unit_of_measure_code' => $item['unit_of_measure_code'],
                    'unit_price' => $item['unit_price'],
                    'unit_weight' => $item['unit_weight'],
                    'subtotal' => $item['subtotal'],
                    'discount' => $item['discount'],
                    'bc_discount' => $item['bc_discount'],
                    'wholesale_discount' => $item['wholesale_discount'],
                    'fake_price' => $item['fake_price'],
                    'with_service' => $item['with_service'],
                    'service_price' => $item['service_price'],
                ]);
            }

            $order->services()->createMany($calc['services']);

            $payment = Payment::create([
                'user_id' => $buyer->id,
                'order_id' => $order->id,
                'invoice_no' => $invoiceNo,
                'provider' => $provider,
                'amount' => $calc['total'],
                'status' => in_array($provider, ['limit', 'cash']) ? 'completed' : 'pending',
            ]);
        });

        Cart::where('user_id', $actingUser->id)
            ->whereIn('id', $request->cart_ids)
            ->delete();

        return ['order' => $order, 'invoiceNo' => $invoiceNo, 'payment' => $payment, 'buyer' => $buyer];
    }

    public function generatePDF($orderItems, $invoiceNumber, $payment): void
    {
        $user = $orderItems->user ?? auth()->user();

        $totalCost = $orderItems->sum('subtotal') + $payment->delivery_cost;

        $viewVars = [
            'payment' => $payment,
            'order' => $orderItems,
            'invoiceNumber' => $invoiceNumber,
            'user' => $user,
            'tbcIBAN' => config('payments.tbc.iban'),
            'bogIBAN' => config('payments.bog.iban'),
            'totalAmount' => $totalCost,
        ];

        $fileName = 'invoice_'.$invoiceNumber.'.pdf';

        dispatch(function () use ($viewVars, $invoiceNumber, $fileName, $user) {
            $this->pdfService->generate($viewVars, $fileName);
            $pdfUrl = route('download.file', ['filename' => $fileName]);
            $this->smsService->send($user->phone, "Your invoice #{$invoiceNumber} is ready. Download: {$pdfUrl}");
        });
    }

    public function success(string $invoice): Response
    {
        session()->forget('invoice_no');

        return Inertia::render('Payment/InvoiceSuccess', [
            'invoiceNumber' => $invoice,
        ]);
    }

    public function limitSuccess(string $invoice): Response
    {
        session()->forget('invoice_no');

        return Inertia::render('Payment/LimitSuccess', [
            'invoiceNumber' => $invoice,
        ]);
    }

    public function download(string $filename)
    {
        $filename = basename($filename);

        if (str_ends_with($filename, '.pdf')) {
            $path = "invoices/{$filename}";
        } elseif (Storage::disk('public')->exists("invoices/invoice_{$filename}.pdf")) {
            $path = "invoices/invoice_{$filename}.pdf";
        } else {
            $path = "invoices/order_{$filename}.pdf";
        }

        if (! Storage::disk('public')->exists($path)) {
            abort(404, 'Invoice file not found.');
        }

        return Storage::disk('public')->download($path, basename($path));
    }
}
