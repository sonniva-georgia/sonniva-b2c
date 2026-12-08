<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendOrderEmailJob;
use App\Jobs\SendOrderToBCJob;
use App\Mail\ReadyOrderEmail;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\SmsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class AdminOrderController extends Controller
{
    public function __construct(protected SmsService $smsService) {}

    public function index(Request $request): Response
    {
        $status = $request->input('status', 'pending');

        $orders = $this->filteredOrders($request, $status)
            ->with([
                'user:id,name,lastname,phone,tax_id',
                'payment:id,order_id,provider,status,amount,invoice_no,transaction_id',
                'items:id,order_id,quantity,unit_price,subtotal,discount,wholesale_discount,fake_price',
            ])
            ->latest()
            ->paginate($request->integer('per_page', 20))
            ->through(fn ($order) => [
                'id' => $order->id,
                'invoice_no' => $order->invoice_no,
                'status' => $order->status,
                'delivery_type' => $order->delivery_type,
                'subtotal' => $order->subtotal,
                'total' => $order->total,
                'discount_total' => $order->discountTotal(),
                'created_at' => $order->created_at,
                'invoiced_at' => $order->invoiced_at,
                'approved_at' => $order->approved_at,
                'ready_at' => $order->ready_at,
                'tracking_number' => $order->tracking_number,
                'dispatched_at' => $order->dispatched_at,
                'delivered_at' => $order->delivered_at,
                'user' => $order->user ? [
                    'name' => trim($order->user->name.' '.$order->user->lastname),
                    'phone' => $order->user->phone,
                    'tax_id' => $order->user->tax_id,
                ] : null,
                'payment' => $order->payment ? [
                    'provider' => $order->payment->provider,
                    'status' => $order->payment->status,
                    'transaction_id' => $order->payment->transaction_id,
                    'amount' => $order->payment->amount,
                    'invoice_no' => $order->payment->invoice_no,
                ] : null,
            ]);

        $unseenCounts = Order::selectRaw('status, count(*) as count')
            ->whereNull('seen_at')
            ->whereIn('status', ['pending', 'paid', 'limit'])
            ->groupBy('status')
            ->pluck('count', 'status');

        if (in_array($status, ['pending', 'paid', 'limit'])) {
            Order::where('status', $status)->whereNull('seen_at')->update(['seen_at' => now()]);
        }

        return Inertia::render('Admin/orders/Index', [
            'orders' => Inertia::defer(fn () => $orders),
            'ordersSummary' => Inertia::defer(fn () => $this->ordersSummary($request, $status)),
            'unseenCounts' => $unseenCounts,
            'status' => $status,
        ]);
    }

    private function filteredOrders(Request $request, string $status): Builder
    {
        return Order::query()
            ->whereNot('status', 'awaiting_payment')
            ->where('status', $status)
            ->when($status === 'pending' && $request->filled('start_date'), fn ($q) => $q->whereDate('invoiced_at', '>=', $request->start_date))
            ->when($status === 'pending' && $request->filled('end_date'), fn ($q) => $q->whereDate('invoiced_at', '<=', $request->end_date))
            ->when(in_array($status, ['paid', 'limit']) && $request->filled('start_date'), fn ($q) => $q->whereDate('approved_at', '>=', $request->start_date))
            ->when(in_array($status, ['paid', 'limit']) && $request->filled('end_date'), fn ($q) => $q->whereDate('approved_at', '<=', $request->end_date))
            ->when(in_array($status, ['ready', 'delivered']) && $request->filled('approved_start'), fn ($q) => $q->whereDate('approved_at', '>=', $request->approved_start))
            ->when(in_array($status, ['ready', 'delivered']) && $request->filled('approved_end'), fn ($q) => $q->whereDate('approved_at', '<=', $request->approved_end))
            ->when($status === 'ready' && $request->filled('ready_start'), fn ($q) => $q->whereDate('ready_at', '>=', $request->ready_start))
            ->when($status === 'ready' && $request->filled('ready_end'), fn ($q) => $q->whereDate('ready_at', '<=', $request->ready_end))
            ->when($status === 'delivered' && $request->filled('delivered_start'), fn ($q) => $q->whereDate('delivered_at', '>=', $request->delivered_start))
            ->when($status === 'delivered' && $request->filled('delivered_end'), fn ($q) => $q->whereDate('delivered_at', '<=', $request->delivered_end))
            ->when($request->filled('invoice_no'), fn ($q) => $q->where('invoice_no', 'like', '%'.$request->string('invoice_no').'%'))
            ->when($request->filled('amount'), fn ($q) => $q->where('total', 'like', '%'.$request->string('amount').'%'))
            ->when($request->filled('tax_id'), fn ($q) => $q->whereHas('user', fn ($u) => $u->where('tax_id', 'like', '%'.$request->string('tax_id').'%')))
            ->when($request->filled('customer_name'), fn ($q) => $q->whereHas('user', function ($u) use ($request) {
                $name = '%'.$request->string('customer_name').'%';
                $u->where('name', 'like', $name)
                    ->orWhere('lastname', 'like', $name)
                    ->orWhereRaw("concat(name, ' ', lastname) like ?", [$name]);
            }));
    }

    /**
     * Totals across every order matching the current tab + date filters, not just the visible page.
     *
     * @return array{count: int, before: float, after: float, discount: float}
     */
    private function ordersSummary(Request $request, string $status): array
    {
        $after = (float) $this->filteredOrders($request, $status)->sum('total');
        $wholesaleDiscount = (float) $this->filteredOrders($request, $status)->sum('wholesale_discount');

        // Mirrors the per-line logic of Order::discountTotal(), summed in SQL so it can span all filtered orders.
        $lineTotal = '(subtotal - COALESCE(service_price, 0) * quantity)';
        $lineDiscount = (float) OrderItem::query()
            ->whereIn('order_id', $this->filteredOrders($request, $status)->select('id'))
            ->selectRaw("COALESCE(SUM(CASE
                WHEN wholesale_discount > 0 THEN 0
                WHEN discount > 0 AND discount < 100 THEN {$lineTotal} / (1 - discount / 100.0) - {$lineTotal}
                WHEN fake_price * quantity > {$lineTotal} THEN fake_price * quantity - {$lineTotal}
                ELSE 0 END), 0) as agg")
            ->value('agg');

        $discount = round($wholesaleDiscount + $lineDiscount, 2);

        return [
            'count' => $this->filteredOrders($request, $status)->count(),
            'after' => round($after, 2),
            'discount' => $discount,
            'before' => round($after + $discount, 2),
        ];
    }

    public function show(Order $order)
    {
        $order->load([
            'items.item:id,no,name',
            'services.service:id,no,name',
            'payment',
            'user:id,name,lastname,phone,tax_id',
        ]);

        return response()->json([
            'order' => [
                'id' => $order->id,
                'invoice_no' => $order->invoice_no,
                'status' => $order->status,
                'delivery_type' => $order->delivery_type,
                'delivery_cost' => $order->delivery_cost,
                'city' => $order->city,
                'branch' => $order->branch,
                'address' => $order->address,
                'apartment_number' => $order->apartment_number,
                'subtotal' => $order->subtotal,
                'wholesale_discount' => $order->wholesale_discount,
                'discount_total' => $order->discountTotal(),
                'total' => $order->total,
                'comment' => $order->comment,
                'created_at' => $order->created_at,
                'approved_at' => $order->approved_at,
                'ready_at' => $order->ready_at,
                'tracking_number' => $order->tracking_number,
                'dispatched_at' => $order->dispatched_at,
                'delivered_at' => $order->delivered_at,
                'user' => $order->user,
                'payment' => $order->payment,
                'items' => $order->items->map(fn ($oi) => [
                    'id' => $oi->id,
                    'item_no' => $oi->item?->no,
                    'item_name' => $oi->item?->name,
                    'quantity' => $oi->quantity,
                    'unit_of_measure_code' => $oi->unit_of_measure_code,
                    'unit_price' => $oi->unit_price,
                    'unit_weight' => $oi->unit_weight,
                    'subtotal' => $oi->subtotal,
                    'discount' => $oi->discount,
                    'wholesale_discount' => $oi->wholesale_discount,
                    'fake_price' => $oi->fake_price,
                    'with_service' => $oi->with_service,
                    'service_price' => $oi->service_price,
                ]),
                'services' => $order->services->map(fn ($os) => [
                    'id' => $os->id,
                    'no' => $os->service->no,
                    'name' => $os->service->name,
                    'quantity' => $os->quantity,
                    'unit_price' => $os->unit_price,
                    'subtotal' => $os->subtotal,
                ]),
            ],
        ]);
    }

    public function approve(Order $order): RedirectResponse
    {
        $order->load(['user', 'payment']);

        $order->update([
            'status' => 'paid',
            'approved_at' => now(),
        ]);

        $order->payment()->whereNot('status', 'completed')->update(['status' => 'completed']);

        if ($order->payment) {
            SendOrderEmailJob::dispatch($order->id, $order->payment->id, $order->invoice_no, $order->user);
        }

        SendOrderToBCJob::dispatch($order);

        return redirect()->back()->with('message', 'Order approved.');
    }

    public function markAsReady(Request $request, Order $order): RedirectResponse
    {
        $order->update([
            'status' => 'ready',
            'ready_at' => now(),
        ]);

        if ($request->boolean('inform_user', true)) {
            $order->load('user');
            $invoice = $order->invoice_no;

            $message = match ($order->delivery_type) {
                'office' => "თქვენი შეკვეთა ინვოისის ნომრით (#{$invoice}) მზად არის. შეგიძლიათ გაიტანოთ ადგილიდან.",
                'tbilisi', 'regions' => "თქვენი შეკვეთა ინვოისის ნომრით (#{$invoice}) მზად არის. შეკვეთა გამოგზავნილია მისამართზე.",
                default => "თქვენი შეკვეთა ინვოისის ნომრით (#{$invoice}) მზად არის.",
            };

            $this->smsService->send($order->user->phone, $message, true);

            if ($order->user->email) {
                Mail::to($order->user->email)->queue(new ReadyOrderEmail($message));
            }
        }

        return redirect()->back()->with('message', 'Order marked as ready.');
    }

    public function markAsDispatched(Request $request, Order $order): RedirectResponse
    {
        $request->validate([
            'tracking_number' => ['nullable', 'string', 'max:255'],
        ]);

        $order->update([
            'status' => 'dispatched',
            'dispatched_at' => now(),
            'tracking_number' => $request->input('tracking_number') ?: null,
        ]);

        return redirect()->back()->with('message', 'Order marked as dispatched.');
    }

    public function markAsDelivered(Order $order): RedirectResponse
    {
        $order->update([
            'status' => 'delivered',
            'delivered_at' => now(),
        ]);

        return redirect()->back()->with('message', 'Order marked as delivered.');
    }

    public function cancel(Order $order): RedirectResponse
    {
        $order->load('user');
        $order->update(['status' => 'cancelled']);

        $invoice = $order->invoice_no;
        $message = "სამწუხაროდ, თქვენი შეკვეთა ინვოისი ნომრით #{$invoice} უარყოფილია. დამატებითი ინფორმაციისთვის დაგვიკავშირდით.";

        $this->smsService->send($order->user->phone, $message, true);

        return redirect()->back()->with('message', 'Order cancelled.');
    }

    public function sendPdf(Request $request, Order $order): RedirectResponse
    {
        $order->load('payment');

        if ($request->boolean('send_to_email', true) && $order->payment) {
            SendOrderEmailJob::dispatch($order->id, $order->payment->id, $order->invoice_no);
        }

        if ($request->boolean('send_to_bc', true)) {
            SendOrderToBCJob::dispatch($order);
        }

        return redirect()->back()->with('message', 'PDF sent.');
    }

    public function sendToOnway(Order $order): RedirectResponse
    {
        $order->load(['user:id,name,lastname,phone,phone_country', 'items']);

        $payload = [
            'username' => config('onway.username'),
            'key' => config('onway.key'),
            'from_city' => config('onway.from.city'),
            'from_name' => config('onway.from.name'),
            'from_phone' => config('onway.from.phone'),
            'from_address' => config('onway.from.address'),
            'from_company' => config('onway.from.company'),
            'to_city' => $order->city,
            'to_name' => trim($order->user->name.' '.$order->user->lastname),
            'to_phone' => $order->user->local_phone,
            'to_address' => $order->address ?? $order->city,
            'to_company' => $order->user->user_type === 'legal_entity' ? $order->user->name : null,
            'payment' => 3,
            'payer' => 3,
            'weight' => max($order->items->sum(fn ($i) => $i->unit_weight * $i->quantity), 0.1),
            'quantity' => 1,
            'service_level' => 1,
            'order_number' => $order->invoice_no,
        ];

        $response = Http::post(config('onway.url'), $payload);

        if ($response->failed()) {
            return redirect()->back()->withErrors(['message' => 'Onway API error: '.$response->body()]);
        }

        $result = $response->json();

        if (! empty($result['error'])) {
            return redirect()->back()->withErrors(['message' => 'Onway error: '.$result['error']]);
        }

        return redirect()->back()->with('message', 'Order sent to Onway successfully.');
    }

    public function destroy(Order $order): RedirectResponse
    {
        $order->delete();

        return redirect()->back()->with('message', 'Order deleted.');
    }
}
