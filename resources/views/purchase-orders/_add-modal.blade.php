{{--
    "New Purchase Order" pop-up on the Purchase Orders page.
    Same look as the Add Customer and New Sale modals.
    Opened by: window.dispatchEvent(new CustomEvent('open-add-po'))
--}}
@php
    $input = 'w-full rounded-lg border-slate-300 text-[15px] px-3.5 py-2.5 focus:border-slate-500 focus:ring-slate-500';
    $isThisForm = old('_form') === 'add-po';
@endphp

<div x-data="{ open: {{ $isThisForm && $errors->any() ? 'true' : 'false' }} }"
     @open-add-po.window="open = true"
     @keydown.escape.window="open = false">

    <div x-show="open" style="display: none"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-2 sm:p-4"
         @click.self="open = false">

        <div class="bg-white rounded-2xl shadow-xl w-full max-w-5xl max-h-[90vh] overflow-y-auto">

            {{-- Header --}}
            <div class="flex items-center justify-between px-5 sm:px-8 py-5 border-b border-slate-100 sticky top-0 bg-white z-10">
                <div>
                    <h2 class="text-lg font-semibold">New Purchase Order</h2>
                    <p class="text-xs text-slate-400">PO No: <span class="font-medium text-slate-700">{{ $poNo }}</span></p>
                </div>
                <button type="button" @click="open = false" aria-label="Close"
                        class="w-9 h-9 rounded-full border border-slate-200 text-slate-500 hover:bg-slate-50">✕</button>
            </div>

            <form method="POST" action="{{ route('purchase-orders.store') }}" class="px-4 sm:px-8 py-6"
                  data-confirm="Submit this purchase order for the Operational Manager's approval?"
                  data-confirm-title="Submit purchase order" data-confirm-button="Yes, submit">
                @csrf
                <input type="hidden" name="_form" value="add-po">

                @if ($isThisForm && $errors->any())
                    <div class="mb-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                        <ul class="list-disc pl-5 space-y-0.5">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{-- Purchase order information --}}
                <div class="border border-slate-200 rounded-xl p-4 sm:p-6 mb-5">
                    <h3 class="font-semibold text-[15px]">Purchase Order Information</h3>
                    <p class="text-xs text-slate-400 mb-5">The Operational Manager approves it before it is sent to the supplier.</p>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                        <div class="sm:col-span-2">
                            <label class="block text-sm font-medium mb-1.5">Supplier</label>
                            <select name="supplier_id" class="{{ $input }}">
                                <option value="">Select supplier...</option>
                                @foreach ($activeSuppliers as $supplier)
                                    <option value="{{ $supplier->id }}" @selected(old('supplier_id') == $supplier->id)>
                                        {{ $supplier->name }} · {{ $supplier->credit_terms_days ? $supplier->credit_terms_days . '-day credit' : 'cash' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1.5">PO Date</label>
                            <input type="date" name="order_date" value="{{ old('order_date', now()->toDateString()) }}" class="{{ $input }}">
                        </div>
                        <div>
                            <label class="block text-sm font-medium mb-1.5">Expected Delivery <span class="font-normal text-slate-400">(optional)</span></label>
                            <input type="date" name="expected_date" value="{{ old('expected_date') }}" class="{{ $input }}">
                        </div>
                        <div class="sm:col-span-2 lg:col-span-4">
                            <label class="block text-sm font-medium mb-1.5">Remarks <span class="font-normal text-slate-400">(optional)</span></label>
                            <input type="text" name="remarks" value="{{ old('remarks') }}" placeholder="Delivery address, contact, special instructions" class="{{ $input }}">
                        </div>
                    </div>
                </div>

                {{-- Items (same table used on the Customer Order and Purchase Order pages) --}}
                <div class="[&>div]:border-slate-200 [&>div]:shadow-none">
                    @include('partials.order-items', [
                        'products' => $products, 'rows' => [], 'priceField' => 'unit_cost',
                        'priceLabel' => 'Unit Cost', 'priceAttr' => 'unit_cost',
                    ])
                </div>

                {{-- Footer --}}
                <div class="flex justify-end gap-3 mt-6">
                    <button type="button" @click="open = false"
                            class="px-6 py-2.5 rounded-lg bg-slate-100 text-[15px] hover:bg-slate-200">Cancel</button>
                    <button class="px-6 py-2.5 rounded-lg bg-slate-900 text-white text-[15px] hover:bg-slate-700">Submit for Approval</button>
                </div>
            </form>
        </div>
    </div>
</div>