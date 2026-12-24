@extends('layouts.admin')

@section('title', 'Order '.$order->order_number)
@section('page_subtitle', 'Complete order details, actions, payment, shipping, and notes.')

@section('content')
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('admin.orders.invoice.print', $order) }}" target="_blank" class="btn btn-outline-secondary">Print Invoice</a>
        <a href="{{ route('admin.orders.label.print', $order) }}" target="_blank" class="btn btn-outline-secondary">Print Shipping Label</a>
        @if($order->hasDelhiveryAwb())
            <a href="{{ route('admin.orders.label.delhivery', $order) }}" target="_blank" class="btn btn-outline-dark">
                <i class="bi bi-file-earmark-pdf me-1"></i>{{ __('Shipping Label(Delhivery)') }}
            </a>
        @endif
        @if($order->hasShadowfaxAwb())
            <a href="{{ route('admin.orders.label.shadowfax', $order) }}" target="_blank" class="btn btn-outline-dark">
                <i class="bi bi-file-earmark-pdf me-1"></i>{{ __('Shipping Label(Shadowfax)') }}
            </a>
        @endif
        @if(! in_array($order->payment_status, ['paid', 'refunded'], true) && auth()->user()->canAccessAdminModule('prepayment_orders'))
            <a href="{{ route('admin.prepayment-orders.edit', $order) }}" class="btn btn-outline-primary">
                <i class="bi bi-link-45deg me-1"></i>{{ __('Manage Prepayment / Payment Link') }}
            </a>
        @endif
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h6 class="mb-3">Customer Information</h6>
                <p class="mb-1"><strong>Name:</strong> {{ $order->customer_name ?: ($order->shippingAddress->name ?? $order->user->name ?? 'N/A') }}</p>
                <p class="mb-1"><strong>Email:</strong> {{ $order->customer_email ?: ($order->shippingAddress->email ?? $order->user->email ?? 'N/A') }}</p>
                <p class="mb-1"><strong>Phone:</strong> {{ $order->customer_phone ?: ($order->shippingAddress->phone ?? 'N/A') }}</p>
                <p class="mb-1"><strong>Full Address:</strong> {{ $order->shippingAddress?->fullAddress() ?: optional($order->address)->line1 }}</p>
                <p class="mb-1"><strong>Pincode:</strong> {{ $order->shippingAddress->pincode ?? optional($order->address)->pincode ?? 'N/A' }}</p>
                <p class="mb-1"><strong>City:</strong> {{ $order->shippingAddress->city ?? optional($order->address)->city ?? 'N/A' }}</p>
                <p class="mb-0"><strong>State:</strong> {{ $order->shippingAddress->state ?? optional($order->address)->state ?? 'N/A' }}</p>
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h6 class="mb-3">Payment Details</h6>
                <p class="mb-1"><strong>Payment Method:</strong> {{ strtoupper((string) $order->payment_method) ?: 'N/A' }}</p>
                <p class="mb-1"><strong>Transaction ID:</strong> {{ $order->transaction_id ?: $order->payment_ref ?: 'N/A' }}</p>
                <p class="mb-1"><strong>Razorpay Payment ID:</strong> {{ $order->razorpay_payment_id ?: 'N/A' }}</p>
                <p class="mb-0"><strong>Payment Status:</strong> {{ ucfirst((string) $order->payment_status) }}</p>
            </div></div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4"><div class="card-body">
        <h6 class="mb-3">Admin Actions</h6>
        <div class="row g-2">
            <div class="col-lg-8">
                <div class="d-flex flex-wrap gap-2">
                    @foreach(['confirmed' => 'Confirm Order', 'processing' => 'Mark as Processing', 'packed' => 'Mark as Packed', 'shipped' => 'Mark as Shipped', 'delivered' => 'Mark as Delivered', 'cancelled' => 'Cancel Order'] as $status => $label)
                        <form method="post" action="{{ route('admin.orders.status', $order) }}">
                            @csrf
                            <input type="hidden" name="status" value="{{ $status }}">
                            <button class="btn btn-sm {{ $status === 'cancelled' ? 'btn-outline-danger' : 'btn-outline-primary' }}">{{ $label }}</button>
                        </form>
                    @endforeach
                </div>
            </div>
            <div class="col-lg-4">
                <form method="post" action="{{ route('admin.orders.payment', $order) }}" class="d-flex gap-2">
                    @csrf
                    <select class="form-select form-select-sm" name="payment_status">
                        @foreach(\App\Models\Order::paymentStatusOptions() as $k => $v)
                            <option value="{{ $k }}" @selected($order->payment_status === $k)>{{ $v }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-primary">Update</button>
                </form>
            </div>
        </div>
    </div></div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-header"><strong>Products</strong></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 admin-table">
                <thead><tr><th>Image</th><th>Name</th><th>SKU</th><th>Weight</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead>
                <tbody>
                    @foreach($order->items as $item)
                        @php
                            $img = $item->product_image ?: optional($item->variant)->variantImageUrl();
                            $sku = $item->sku ?: optional($item->variant)->sku;
                            $weight = $item->weight_kg ?: optional(optional($item->variant)->product)->weight_kg;
                        @endphp
                        <tr>
                            <td>@if($img)<img src="{{ $img }}" alt="" style="width:54px;height:54px;object-fit:cover;border-radius:8px;">@else N/A @endif</td>
                            <td>{{ $item->product_name }}</td>
                            <td>{{ $sku ?: 'N/A' }}</td>
                            <td>{{ $weight ? rtrim(rtrim(number_format((float) $weight, 3, '.', ''), '0'), '.').' kg' : 'N/A' }}</td>
                            <td>{{ $item->qty }}</td>
                            <td>₹{{ number_format((float) $item->unit_price, 0) }}</td>
                            <td>₹{{ number_format((float) $item->line_total, 0) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h6 class="mb-3">{{ $order->courierDisplayName() ?: __('Courier') }} {{ __('shipping') }}</h6>
                <form method="post" action="{{ route('admin.orders.shipping', $order) }}" class="row g-2 mb-3">
                    @csrf
                    <div class="col-md-5">
                        <label class="form-label small mb-1" for="adminCourierName">Courier</label>
                        <input id="adminCourierName" type="text" name="courier_name" value="{{ old('courier_name', $order->courierDisplayName()) }}" placeholder="Delhivery" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small mb-1" for="adminAwb">AWB / Waybill</label>
                        <input id="adminAwb" type="text" name="tracking_id" value="{{ old('tracking_id', $order->awb()) }}" class="form-control form-control-sm" placeholder="AWB / tracking number">
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-2">
                        <button class="btn btn-sm btn-primary">Save AWB</button>
                    </div>
                </form>
                @if($order->awb())
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <form method="post" action="{{ route('admin.orders.tracking.refresh', $order) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-primary">{{ __('Refresh tracking now') }}</button>
                        </form>
                        <form method="post" action="{{ route('admin.orders.send-dispatch-mail', $order) }}">
                            @csrf
                            <button class="btn btn-sm btn-outline-success">
                                <i class="bi bi-envelope-check me-1"></i>{{ $order->dispatched_mail_sent_at ? __('Resend Dispatch Email') : __('Send Dispatch Email') }}
                            </button>
                        </form>
                    </div>
                @elseif($order->status === 'shipped')
                    <form method="post" action="{{ route('admin.orders.send-dispatch-mail', $order) }}" class="mb-3">
                        @csrf
                        <button class="btn btn-sm btn-outline-success">
                            <i class="bi bi-envelope-check me-1"></i>{{ $order->dispatched_mail_sent_at ? __('Resend Dispatch Email') : __('Send Dispatch Email') }}
                        </button>
                    </form>
                @endif
                @if($order->dispatched_mail_sent_at)
                    <p class="mb-1 small text-success"><i class="bi bi-check-circle-fill me-1"></i><strong>Dispatch email sent:</strong> {{ $order->dispatched_mail_sent_at->tz('Asia/Kolkata')->format('d M Y, h:i A') }}</p>
                @endif
                <p class="mb-1"><strong>Current status:</strong> {{ $order->delhivery_status ?: 'Awaiting scans' }}</p>
                <p class="mb-1"><strong>Location:</strong> {{ $order->delhivery_location ?: 'N/A' }}</p>
                <p class="mb-1"><strong>Last synced:</strong> {{ $order->delhivery_last_synced_at?->tz('Asia/Kolkata')->format('d M Y, h:i A') ?: 'Not yet' }}</p>
                <p class="mb-0"><strong>Delivery Date:</strong> {{ $order->delivery_date?->format('d M Y') ?: 'N/A' }}</p>
                @if($order->trackingEvents->isNotEmpty())
                    <hr>
                    <p class="small text-muted mb-2">Stored scan history</p>
                    <ul class="small mb-0 ps-3">
                        @foreach($order->trackingEvents as $event)
                            <li class="mb-1">
                                <strong>{{ $event->status }}</strong>
                                @if($event->location) · {{ $event->location }}@endif
                                @if($event->scanned_at)
                                    <span class="text-muted"> · {{ $event->scanned_at->tz('Asia/Kolkata')->format('d M Y, h:i A') }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div></div>
        </div>
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                <h6 class="mb-3">Order Summary</h6>
                <p class="mb-1 d-flex justify-content-between"><span>Subtotal</span><strong>₹{{ number_format((float) $order->subtotal, 0) }}</strong></p>
                @php
                    $shippingTotal = (float) ($order->shipping ?? 0);
                    $shippingGst = $shippingTotal > 0 ? round($shippingTotal * (18 / 118)) : 0;
                    $shippingBase = $shippingTotal > 0 ? round($shippingTotal - $shippingGst) : 0;
                @endphp
                <p class="mb-1 d-flex justify-content-between">
                    <span>Shipping Charge <small class="text-muted">(incl. 18% GST)</small></span>
                    <strong>₹{{ number_format($shippingTotal, 0) }}</strong>
                </p>
                @if($shippingTotal > 0)
                    <p class="mb-1 d-flex justify-content-between text-muted small ps-2">
                        <span>&bull; Net Shipping</span>
                        <span>₹{{ number_format($shippingBase, 0) }}</span>
                    </p>
                    <p class="mb-1 d-flex justify-content-between text-muted small ps-2">
                        <span>&bull; Shipping GST (18%)</span>
                        <span>₹{{ number_format($shippingGst, 0) }}</span>
                    </p>
                @endif
                <p class="mb-1 d-flex justify-content-between"><span>Discount</span><strong>-₹{{ number_format((float) $order->discount, 0) }}</strong></p>
                <p class="mb-1 d-flex justify-content-between"><span>Tax/GST</span><strong>₹{{ number_format((float) $order->tax_amount, 0) }}</strong></p>
                <hr>
                <p class="mb-0 d-flex justify-content-between"><span>Grand Total</span><strong>₹{{ number_format((float) $order->total, 0) }}</strong></p>
            </div></div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mt-4">
        <div class="card-body">
            <h6 class="mb-4 fw-bold">Order Activity History</h6>
            @if($order->activityLogs->isEmpty())
                <p class="text-muted mb-0 small">No activities recorded for this order yet.</p>
            @else
                <div class="position-relative ps-4" style="border-left: 2px solid #e9ecef; margin-left: 10px;">
                    @foreach($order->activityLogs as $log)
                        <div class="mb-4 position-relative">
                            <!-- Timeline Dot Indicator -->
                            <div class="position-absolute rounded-circle bg-primary" 
                                 style="width: 12px; height: 12px; left: -37px; top: 5px; border: 2px solid #fff; box-shadow: 0 0 0 2px #cfe2ff;">
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="fw-semibold text-dark">{{ $log->activity }}</span>
                                <small class="text-muted">{{ $log->created_at->tz('Asia/Kolkata')->format('d M Y, h:i A') }}</small>
                            </div>
                            <p class="text-muted mb-1 small">{{ $log->description }}</p>
                            <small class="text-secondary d-block" style="font-size: 0.75rem;">
                                By: 
                                @if($log->user)
                                    <strong>{{ $log->user->name }}</strong> ({{ ucfirst($log->user->role) }})
                                @else
                                    <span class="text-muted italic">System / Customer</span>
                                @endif
                            </small>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
@endsection
