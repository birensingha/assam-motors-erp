@extends('layouts.erp')
@section('title', 'Website Services — Assam Motors')
@section('topbar_title', 'Website Service Management')
@section('content')
<style>
.am247-wrap{max-width:1180px;margin:0 auto}
.am247-head,.am247-summary{display:flex;gap:12px;align-items:center;justify-content:space-between;flex-wrap:wrap}
.am247-card{background:#fff;border:1px solid #dce3ec;border-radius:9px;margin:10px 0;padding:15px}
.am247-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:14px 0}
.am247-grid label{font-weight:600;font-size:13px;display:grid;gap:5px}
.am247-grid input,.am247-grid select,.am247-grid textarea{width:100%;padding:9px;border:1px solid #bfcad8;border-radius:6px;font:inherit}
.am247-grid .wide{grid-column:1/-1}
.am247-actions{display:flex;gap:9px;flex-wrap:wrap;align-items:center}
.am247-actions .btn{padding:7px 12px}
.am247-state{font-size:12px;font-weight:700;color:#525f70}
.am247-price{font-weight:700;color:#195b3d}
.am247-help{font-size:12px;color:#5d6877}
.am247-summary{cursor:pointer}
.am247-service-name{font-size:15px;font-weight:700}
.am247-status{padding:4px 8px;background:#f0f4fa;border-radius:20px}
</style>
<div class="am247-wrap">
  <div class="am247-head">
    <div><h1>Website Service Management</h1><p>Configuration → Manage all public website services, banner buttons, images, pricing, offers, sorting and bookings.</p></div>
    <a class="btn" href="{{ route('erp.configuration') }}">Back to Configuration</a>
  </div>

  @if(session('status'))<div role="status" class="am247-card" style="color:#145933;background:#effaf3">{{ session('status') }}</div>@endif
  @if($errors->any())
    <div role="alert" class="am247-card" style="background:#fff0f0;color:#952424">
      @foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach
    </div>
  @endif

  <div class="am247-card">
    <h2 style="margin:0 0 5px;font-size:17px">Existing PDI pricing</h2>
    <div class="am247-head">
      <div>
        <strong>Pre-Delivery Inspection</strong>
        <div class="am247-price">₹{{ number_format($pdi['payable_paise']/100, 2) }} payable
          <span class="am247-help"> / ₹{{ number_format($pdi['regular_paise']/100, 2) }} regular</span></div>
        <div class="am247-help">Linked to the existing ERP PDI rate and booking quote. No duplicate rate is created.</div>
      </div>
      <a class="btn btn-primary" href="{{ route('erp.website-pdi-pricing.index') }}">Manage PDI Pricing</a>
    </div>
  </div>

  <details class="am247-card">
    <summary class="am247-summary"><strong>+ Add Website Service</strong><span class="am247-help">Creates draft; publication is a separate step</span></summary>
    <form method="post" enctype="multipart/form-data" action="{{ route('erp.website-services.store') }}">
      @csrf
      <div class="am247-grid">
        <label>Website service key <input required name="service_key" value="{{ old('service_key') }}" placeholder="e.g. car-wash" pattern="[a-z0-9]+(-[a-z0-9]+)*"></label>
        <label>Service name <input required maxlength="180" name="name" value="{{ old('name') }}" placeholder="Car Wash"></label>
        <label>Category <input required maxlength="100" name="category" value="{{ old('category','General') }}"></label>
        <label>Pricing Method <select name="price_mode" required><option value="quote">Quotation / After Inspection</option><option value="fixed">Fixed Website Price</option></select></label>
        <label>Regular Price (₹) — required for Fixed Price <input type="number" min="0" max="1000000" step=".01" name="regular_price" value="{{ old('regular_price','0') }}"></label>
        <label>Discount (%) <input required type="number" min="0" max="99.99" step=".01" name="discount_pct" value="{{ old('discount_pct','0') }}"></label>
        <label>Service order <input required type="number" min="0" max="9999" name="sort_order" value="{{ old('sort_order','100') }}"></label>
        <label>Offer <select name="offer_enabled"><option value="0">Disabled</option><option value="1">Enabled</option></select></label>
        <label>Website visibility <select name="is_visible"><option value="1">Visible after publish</option><option value="0">Hidden</option></select></label>
        <label>Allow Website Booking <select name="booking_enabled"><option value="1">Yes</option><option value="0">No — Show only</option></select></label>
        <label>Show in Workshop Banner <select name="show_in_banner"><option value="1">Yes — show button</option><option value="0" selected>No — not featured</option></select></label>
        <label>Service Image (JPG/PNG/WEBP, max 2MB) <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
        <label class="wide">Description <textarea name="description" rows="2" maxlength="4000">{{ old('description') }}</textarea></label>
      </div>
      <button class="btn btn-primary" type="submit">Save New Service Draft</button>
    </form>
  </details>

  <div class="am247-head" style="margin-top:22px">
    <h2 style="margin:0;font-size:18px">Service Catalog ({{ $services->count() }})</h2>
    <span class="am247-help">Published services are synchronized to assammotors.com. Price-on-inspection services create enquiries without inventing fixed prices.</span>
  </div>

  @forelse($services as $service)
    @php
      $base = (int)$service->regular_paise;
      $bps = (int)$service->discount_bps;
      $quoteMode = $service->price_mode === 'quote';
      $invalidPrice = !$quoteMode && $base < 100;
      $net = $quoteMode || $invalidPrice ? null : \App\Support\WebsiteServiceCatalog::payable($base, $bps, (bool)$service->offer_enabled);
    @endphp
    <details class="am247-card">
      <summary class="am247-summary">
        <div>
          <div class="am247-service-name">{{ $service->name }}</div>
          <div class="am247-help">{{ $service->service_key }} · {{ $service->category }} · Revision {{ $service->revision }}</div>
        </div>
        <div class="am247-actions">
          <span class="am247-price">{{ $quoteMode ? 'Price on Inspection' : ($invalidPrice ? 'PRICE REQUIRED — EDIT NOW' : '₹'.number_format($net/100,2)) }}</span>
          <span class="am247-state am247-status">{{ $service->is_archived ? 'ARCHIVED' : ($service->is_published ? 'API PUBLISHED' : 'DRAFT') }}</span>
          @unless($service->is_visible)<span class="am247-state">HIDDEN</span>@endunless
        </div>
      </summary>
      @unless($service->is_archived)
      <form method="post" enctype="multipart/form-data" action="{{ route('erp.website-services.update', $service->service_key) }}">
        @csrf @method('PUT')
        <input type="hidden" name="revision" value="{{ $service->revision }}">
        <div class="am247-grid">
          <label>Service name <input required maxlength="180" name="name" value="{{ $service->name }}"></label>
          <label>Category <input required maxlength="100" name="category" value="{{ $service->category }}"></label>
          <label>Pricing Method <select name="price_mode" required><option value="quote" @selected($quoteMode)>Quotation / After Inspection</option><option value="fixed" @selected(!$quoteMode)>Fixed Website Price</option></select></label>
          <label>Regular Price (₹) — required for Fixed Price <input type="number" min="0" max="1000000" step=".01" name="regular_price" value="{{ number_format($base/100,2,'.','') }}"></label>
          <label>Discount (%) <input required type="number" min="0" max="99.99" step=".01" name="discount_pct" value="{{ number_format($bps/100,2,'.','') }}"></label>
          <label>Service order <input required type="number" min="0" max="9999" name="sort_order" value="{{ $service->sort_order }}"></label>
          <label>Offer <select name="offer_enabled"><option value="0" @selected(!$service->offer_enabled)>Disabled</option><option value="1" @selected($service->offer_enabled)>Enabled</option></select></label>
          <label>Website visibility <select name="is_visible"><option value="1" @selected($service->is_visible)>Visible</option><option value="0" @selected(!$service->is_visible)>Hidden</option></select></label>
          <label>Allow Website Booking <select name="booking_enabled"><option value="1" @selected($service->booking_enabled)>Yes</option><option value="0" @selected(!$service->booking_enabled)>No — Show only</option></select></label>
          <label>Show in Workshop Banner <select name="show_in_banner"><option value="1" @selected($service->show_in_banner)>Yes — display in blue panel</option><option value="0" @selected(!$service->show_in_banner)>No — keep in website service cards only</option></select></label>
          <label>Service Image (JPG/PNG/WEBP, max 2MB) <input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label>
          @if($service->image_path)
            <div><img src="{{ $service->image_path }}" alt="Service image for {{ $service->name }}" style="width:130px;height:75px;object-fit:cover;border-radius:7px;border:1px solid #ddd">
            <label style="display:flex;gap:6px;align-items:center"><input type="checkbox" name="remove_image" value="1"> Remove Image</label></div>
          @endif
          <label class="wide">Description <textarea name="description" rows="2" maxlength="4000">{{ $service->description }}</textarea></label>
        </div>
        <div class="am247-actions"><button class="btn btn-primary" type="submit">Save Changes</button></div>
      </form>
      <div class="am247-actions" style="margin-top:12px">
        <form method="post" action="{{ route('erp.website-services.publish', $service->service_key) }}">
          @csrf
          <input type="hidden" name="revision" value="{{ $service->revision }}">
          <input type="hidden" name="publish" value="{{ $service->is_published ? '0' : '1' }}">
          <button type="submit" class="btn">{{ $service->is_published ? 'Unpublish from API' : 'Publish to API' }}</button>
        </form>
        <form method="post" action="{{ route('erp.website-services.archive', $service->service_key) }}" onsubmit="return confirm('Archive this service? This cannot be undone here.');">
          @csrf
          <input type="hidden" name="revision" value="{{ $service->revision }}">
          <button type="submit" class="btn">Archive</button>
        </form>
      </div>
      <p class="am247-help" style="margin-top:8px">Save and Publish are separate actions. Reload after saving to publish the latest revision. Historical bookings are not modified.</p>
      @else
        <p class="am247-help">Archived and excluded from the public catalog. Previous audit and billing history are retained.</p>
      @endunless
    </details>
  @empty
    <div class="am247-card">No website service records found. The existing website service list can be imported into this master.</div>
  @endforelse
</div>
<script>
(function () {
  // Zero is allowed for quotation-only services, but never for a fixed website price.
  document.querySelectorAll('.am247-wrap form').forEach(function (form) {
    const mode = form.querySelector('select[name="price_mode"]');
    const price = form.querySelector('input[name="regular_price"]');
    if (!mode || !price) return;
    const help = document.createElement('small');
    help.style.color = '#9a3b00';
    help.style.fontSize = '12px';
    price.parentNode.appendChild(help);
    function toggle() {
      const fixed = mode.value === 'fixed';
      price.disabled = !fixed;
      price.min = fixed ? '1' : '0';
      price.required = fixed;
      help.textContent = fixed && Number(price.value || 0) < 1
        ? 'Enter a regular price above ₹0, then Save Changes.'
        : '';
    }
    mode.addEventListener('change', toggle);
    price.addEventListener('input', toggle);
    toggle();
  });
})();
</script>
@endsection
