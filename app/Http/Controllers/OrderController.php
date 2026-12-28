<?php

namespace App\Http\Controllers;

use App\Models\Amenity;
use App\Models\Order;
use App\Services\ExtrasPaymentService;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class OrderController extends Controller
{
    /**
     * Store a newly created order (host or guest).
     */
    public function store(Request $request, ExtrasPaymentService $payments)
    {
        $user = $request->user();

        if ($user->isGuest()) {
            $validated = $request->validate([
                'amenity_id' => 'required|exists:amenities,id',
                'phone' => $this->mpesaNumber(),
            ]);

            $result = $payments->place($user, Amenity::findOrFail($validated['amenity_id']), $validated['phone'] ?? null);

            return redirect()->back()->with($result['status'] === 'failed' ? 'error' : 'success', $result['message']);
        }

        $validated = $request->validate([
            'property_id' => ['required', 'integer', Rule::in($user->propertyIds())],
            // The guest and the extra must belong to that same property.
            'guest_id' => ['required', 'integer', Rule::exists('guests', 'id')->where('property_id', $request->integer('property_id'))],
            'amenity_id' => ['required', 'integer', Rule::exists('amenities', 'id')->where('property_id', $request->integer('property_id'))],
            'status' => 'nullable|in:pending,fulfilled,cancelled',
            'total' => 'required|numeric|min:0',
        ]);

        $this->authorize('create', Order::class);

        Order::create($validated);

        return redirect()->back()->with('success', 'Order created successfully.');
    }

    /** A guest tries a failed payment again. */
    public function pay(Request $request, Order $order, ExtrasPaymentService $payments)
    {
        abort_unless($request->user()->isGuest() && $request->user()->guestRecords()->whereKey($order->guest_id)->exists(), 404);
        $validated = $request->validate(['phone' => $this->mpesaNumber()]);

        $result = $payments->retry($order, $validated['phone'] ?? null);

        return redirect()->back()->with($result['status'] === 'failed' ? 'error' : 'success', $result['message']);
    }

    /** The M-Pesa number for the payment prompt (priced extras only). */
    private function mpesaNumber(): array
    {
        return ['nullable', 'string', 'max:20', function ($attribute, $value, $fail) {
            if ($value && ! Phone::isValid(Phone::toE164($value))) {
                $fail('Enter your M-Pesa number, e.g. 0712 345 678.');
            }
        }];
    }

    /**
     * Display a listing of orders for the host's properties.
     */
    public function index(Request $request)
    {
        $orders = Order::forHost(Auth::user())
            ->with(['guest:id,first_name,last_name', 'property:id,name', 'amenity:id,name'])
            // Orders whose payment failed have their own list: there is nothing to fulfil yet.
            ->when($request->status, fn ($query, $status) => match ($status) {
                'failed' => $query->where('status', 'pending')->where('payment_status', 'failed'),
                'pending' => $query->where('status', 'pending')->where('payment_status', '!=', 'failed'),
                default => $query->where('status', $status),
            })
            ->latest()
            ->paginate(15);

        return Inertia::render('Host/Orders/Index', [
            'orders' => $orders,
            'filters' => $request->only(['status']),
        ]);
    }

    /**
     * Display the specified order.
     */
    public function show(Order $order)
    {
        $this->authorize('view', $order);

        return Inertia::render('Host/Orders/Show', [
            'order' => $order->load(['guest:id,first_name,last_name,email', 'property:id,name,address', 'amenity:id,name']),
        ]);
    }

    /**
     * Update the specified order status.
     */
    public function update(Request $request, Order $order)
    {
        $this->authorize('update', $order);

        $validated = $request->validate([
            'status' => 'required|in:pending,fulfilled,cancelled',
        ]);

        $order->update($validated);

        return redirect()->back()->with('success', 'Order status updated successfully.');
    }

    /**
     * Remove the specified order.
     */
    public function destroy(Order $order)
    {
        $this->authorize('delete', $order);
        $order->delete();

        return redirect()->back()->with('success', 'Order deleted successfully.');
    }
}
