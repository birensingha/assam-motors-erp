// AM247_PRODUCTION_WEBSITE_SERVICES_UI_V1
// Production assammotors.com: published ERP services populate booking selection,
// displayed service price and quote fields. Backend validates independently.
(function () {
  'use strict';
  const ownScript = document.currentScript;
  if (!ownScript || !ownScript.src) return;
  const endpoint = new URL('api/website-services.php', ownScript.src);
  let services = new Map();
  let ready = false;

  function slug(s) {
    return String(s || '').toLowerCase().trim()
      .replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
  }
  function currency(paise) {
    return '₹' + (paise/100).toLocaleString('en-IN', {
      minimumFractionDigits: 0, maximumFractionDigits: 2
    });
  }
  function esc(v) {
    return String(v).replace(/[&<>"']/g, ch =>
      ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[ch]));
  }
  function selectedItem() {
    const select = document.getElementById('bService');
    const option = select?.selectedOptions?.[0];
    const key = option?.dataset?.websiteServiceKey;
    return key ? services.get(key) || null : null;
  }
  function bookingFields() {
    const item = selectedItem();
    if (!ready || !item) return {};
    return {
      website_service_key: item.service_key,
      website_service_quote_paise: item.payable_paise
    };
  }
  function summary(serviceName) {
    const item = selectedItem();
    if (item) {
      const old = item.effective_discount_bps > 0
        ? ' <small style="text-decoration:line-through">' + currency(item.regular_paise) + '</small>'
        : '';
      return '<span>' + esc(item.name) + '</span><strong>' +
        currency(item.payable_paise) + old + '</strong>';
    }
    return '<span>' + esc(serviceName) + '</span><strong>Estimate after inspection</strong>';
  }
  function updatePreview() {
    const item = selectedItem();
    if (!item || (typeof isPdiSelected === 'function' && isPdiSelected())) return;
    const subtitle = document.getElementById('bookingModalSubtitle');
    if (subtitle) subtitle.textContent = item.name + ' — ' + currency(item.payable_paise);
    const summaryEl = document.getElementById('bookingPriceSummary');
    if (summaryEl && summaryEl.querySelector('strong')) summaryEl.innerHTML = summary(item.name);
  }
  function apply(api) {
    if (!api || !Array.isArray(api.services)) throw new Error('Invalid public service catalog');
    const select = document.getElementById('bService');
    if (!select) return;
    services = new Map(api.services
      .filter(item => item.service_key !== 'pdi' && Number.isInteger(item.payable_paise))
      .map(item => [item.service_key, item]));

    // Never alter the separate existing PDI booking mechanism.
    for (const [key, item] of services) {
      let option = [...select.options].find(o =>
        o.dataset.websiteServiceKey === key ||
        slug(o.value) === key ||
        o.value.trim().toLowerCase() === item.name.trim().toLowerCase());
      if (!option) {
        option = document.createElement('option');
        select.appendChild(option);
      }
      option.value = item.name;
      option.textContent = item.name;
      option.dataset.websiteServiceKey = key;
      option.dataset.websiteManaged = 'true';
    }

    // A configured but unpublished/hidden service should not remain bookable
    // merely because its name was originally hardcoded in the old HTML.
    const managed = new Set(Array.isArray(api.managed_keys) ? api.managed_keys : []);
    for (const option of [...select.options]) {
      if (option.value.includes('Pre-Delivery Inspection')) continue;
      const key = option.dataset.websiteServiceKey || slug(option.value);
      if (managed.has(key) && !services.has(key)) {
        if (option.selected) select.value = '';
        option.remove();
      }
    }
    ready = true;
    updatePreview();
  }
  async function load() {
    const response = await fetch(endpoint, { cache: 'no-store', credentials: 'same-origin' });
    if (!response.ok) throw new Error('Website service prices unavailable');
    const data = await response.json();
    apply(data);
    return data;
  }
  async function refreshAndCheck() {
    const current = selectedItem();
    const key = current?.service_key;
    const price = current?.payable_paise;
    try { await load(); }
    catch (_) {
      if (key && typeof showToast === 'function')
        showToast('Service price unavailable. Please try again.');
      return !key;
    }
    if (key && (!services.has(key) || services.get(key).payable_paise !== price)) {
      if (typeof showToast === 'function')
        showToast('Service price updated. Please review the new amount.');
      return false;
    }
    return true;
  }

  window.am247BookingFields = bookingFields;
  window.am247BookingSummary = summary;
  window.am247RefreshAndCheck = refreshAndCheck;
  document.addEventListener('DOMContentLoaded', () => {
    const select = document.getElementById('bService');
    if (select) select.addEventListener('change', updatePreview);
    load().catch(() => {
      ready = false;
      // PDI uses its separate verified production price endpoint and remains unaffected.
      // Never fabricate a price if the ERP catalog is unreachable.
    });
  });
})();