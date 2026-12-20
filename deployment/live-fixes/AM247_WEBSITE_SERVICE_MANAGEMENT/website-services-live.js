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
  function priceText(item) {
    return item.price_mode === 'quote' ? 'Price after inspection' : currency(item.payable_paise);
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
      const old = item.price_mode !== 'quote' && item.effective_discount_bps > 0
        ? ' <small style="text-decoration:line-through">' + currency(item.regular_paise) + '</small>'
        : '';
      return '<span>' + esc(item.name) + '</span><strong>' +
        priceText(item) + old + '</strong>';
    }
    return '<span>' + esc(serviceName) + '</span><strong>Estimate after inspection</strong>';
  }
  function updatePreview() {
    const item = selectedItem();
    if (!item || (typeof isPdiSelected === 'function' && isPdiSelected())) return;
    const subtitle = document.getElementById('bookingModalSubtitle');
    if (subtitle) subtitle.textContent = item.name + ' — ' + priceText(item);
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
      if (!item.booking_enabled) continue;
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
      if (managed.has(key) && (!services.has(key) || !services.get(key).booking_enabled)) {
        if (option.selected) select.value = '';
        option.remove();
      }
    }
    ready = true;
    updatePreview();
    renderPublicCards();
    renderWorkshopBanner();
  }

  // The existing blue "Book Workshop Service" chips are ERP controlled.
  // Never retain hardcoded service names after receiving an authoritative catalog.
  let selectedBannerServiceKey = null;
  function renderWorkshopBanner() {
    const holder = document.querySelector('.service-banner .service-features');
    const action = document.querySelector('.service-banner .service-btn');
    if (!holder || !action) return;
    const featured = [...services.values()]
      .filter(s => s.show_in_banner)
      .sort((a,b) => (a.sort_order || 0) - (b.sort_order || 0) ||
        a.name.localeCompare(b.name));
    const chosen = featured.find(s => s.service_key === selectedBannerServiceKey && s.booking_enabled) ||
      featured.find(s => s.booking_enabled) || null;
    selectedBannerServiceKey = chosen?.service_key || null;
    holder.replaceChildren();
    for (const item of featured) {
      const chip = document.createElement('button');
      chip.type = 'button';
      chip.className = 'service-tag';
      chip.dataset.service = item.name;
      chip.textContent = item.price_mode === 'fixed'
        ? item.name + ' · ' + currency(item.payable_paise) : item.name;
      chip.disabled = !item.booking_enabled;
      chip.setAttribute('aria-pressed', String(item.service_key === selectedBannerServiceKey));
      if (item.service_key === selectedBannerServiceKey) chip.classList.add('active');
      if (item.booking_enabled) {
        chip.addEventListener('click', () => {
          selectedBannerServiceKey = item.service_key;
          renderWorkshopBanner();
        });
      }
      holder.append(chip);
    }
    action.removeAttribute('onclick');
    action.onclick = null;
    action.disabled = !chosen;
    action.textContent = chosen ? 'Book Now →' : 'Booking Unavailable';
    if (chosen) {
      action.onclick = () => {
        if (typeof openBookingModal === 'function') openBookingModal(chosen.name);
        const select = document.getElementById('bService');
        if (select) {
          select.value = chosen.name;
          select.dispatchEvent(new Event('change', { bubbles: true }));
        }
      };
    }
  }

  function renderPublicCards() {
    const row = document.querySelector('.service-pdi-row');
    if (!row || !row.parentNode) return;
    let holder = document.getElementById('am247-website-service-cards');
    if (!holder) {
      holder = document.createElement('section');
      holder.id = 'am247-website-service-cards';
      holder.setAttribute('aria-label', 'Assam Motors workshop services');
      holder.style.cssText = 'margin:22px auto;max-width:1160px;padding:0 12px;';
      row.insertAdjacentElement('afterend', holder);
    }
    const items = [...services.values()].sort((a,b) =>
      (a.sort_order || 0) - (b.sort_order || 0) || a.name.localeCompare(b.name));
    holder.replaceChildren();
    if (!items.length) { holder.hidden = true; return; }
    holder.hidden = false;
    const title = document.createElement('h3');
    title.textContent = 'Workshop Services & Prices';
    title.style.cssText = 'margin:4px 0 14px;font-size:22px;color:#173653;';
    holder.append(title);
    const grid = document.createElement('div');
    grid.style.cssText = 'display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:14px;';
    items.forEach(item => {
      const card = document.createElement('article');
      card.style.cssText = 'background:#fff;border:1px solid #dbe3ed;border-radius:10px;padding:18px;box-shadow:0 4px 14px #102d4d0a;';
      const category = document.createElement('small');
      category.textContent = item.category || 'Workshop Service';
      category.style.cssText = 'display:block;color:#687b8e;font-weight:600;margin-bottom:7px;';
      const heading = document.createElement('h4');
      heading.textContent = item.name;
      heading.style.cssText = 'color:#173653;font-size:17px;margin:0 0 8px;';
      const description = document.createElement('p');
      description.textContent = item.description || '';
      description.style.cssText = 'color:#516174;font-size:13px;min-height:24px;line-height:1.5;';
      const cost = document.createElement('div');
      cost.textContent = priceText(item);
      cost.style.cssText = 'color:#176342;font-size:24px;font-weight:750;margin:12px 0;';
      if (item.price_mode !== 'quote' && item.effective_discount_bps > 0) {
        const old = document.createElement('span');
        old.textContent = ' ' + currency(item.regular_paise);
        old.style.cssText = 'font-size:13px;text-decoration:line-through;color:#8793a1;margin-left:8px;';
        cost.append(old);
      }
      const button = document.createElement('button');
      button.type = 'button';
      button.textContent = item.booking_enabled ? 'Book Service →' : 'Booking temporarily unavailable';
      button.disabled = !item.booking_enabled;
      button.style.cssText = 'background:#143f74;color:white;border:0;border-radius:6px;padding:10px 14px;cursor:pointer;font-weight:650;';
      if(item.booking_enabled) button.addEventListener('click', () => {
        const select = document.getElementById('bService');
        if (select) select.value = item.name;
        if (typeof openBookingModal === 'function') openBookingModal(item.name);
        if (select) select.dispatchEvent(new Event('change', { bubbles: true }));
      });
      if (item.image_url && /^\/uploads\/website-services\/[a-f0-9]{32}\.(jpg|png|webp)$/.test(item.image_url)) {
        const pic = document.createElement('img');
        pic.src = item.image_url;
        pic.alt = item.name;
        pic.loading = 'lazy';
        pic.style.cssText = 'width:100%;height:130px;object-fit:cover;border-radius:8px;margin-bottom:12px;';
        card.append(pic);
      }
      card.append(category,heading,description,cost,button);
      grid.append(card);
    });
    holder.append(grid);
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
    const priceMode = current?.price_mode;
    const canBook = current?.booking_enabled;
    try { await load(); }
    catch (_) {
      if (key && typeof showToast === 'function')
        showToast('Service price unavailable. Please try again.');
      return !key;
    }
    if (key && (!services.has(key) || services.get(key).payable_paise !== price || services.get(key).price_mode !== priceMode || services.get(key).booking_enabled !== canBook)) {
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
      const features = document.querySelector('.service-banner .service-features');
      const action = document.querySelector('.service-banner .service-btn');
      if (features) {
        features.replaceChildren();
        features.textContent = 'Website service list temporarily unavailable';
      }
      if (action) {
        action.removeAttribute('onclick');
        action.onclick = null;
        action.disabled = true;
        action.textContent = 'Booking Unavailable';
      }
      // PDI uses its separate verified production price endpoint and remains unaffected.
      // Never fabricate a price if the ERP catalog is unreachable.
    });
  });
})();