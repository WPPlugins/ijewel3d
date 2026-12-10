/*
 * iJewel 3D for WooCommerce: the 3D on a product page (the iJewel Shopify app's ijewel-viewer.js, for WooCommerce).
 *
 * A "3D" button on the gallery's main photo. Click: the iJewel 3D shows over the photo on desktop, full screen on
 * phones (the back button closes it). On desktop the 3D loads hidden in the background after the page (setting "Load
 * in the background"), and with "Show the 3D first" takes the photo's place once it has loaded (the photo stays in the
 * page, for search engines); on phones nothing loads from iJewel before the tap.
 *
 * The 3D follows the shopper's choice: WooCommerce's variation form (classic themes, and the default block template,
 * which prints the same form) fires found_variation / reset_data and "change" on its selects; the new Add to Cart +
 * Options block keeps the choice in its hidden attribute fields (its script API is locked, so the fields are read
 * after a click or change inside it). Only the "#?" part of the iframe URL changes: no restart of the viewer.
 *
 * The 3D is a child of <body> placed over the photo, never inside the gallery: a gallery that re-renders or moves its
 * items would reload a moved iframe.
 */
(function () {
  'use strict';

  const core = window.Ijewel3dCore;
  const configElement = document.getElementById('ijewel3d-config');
  if (!core || !configElement || window.ijewel3dViewerMounted) {
    return;
  }
  let config;
  try {
    config = JSON.parse(configElement.textContent || '{}');
  } catch (error) {
    return;
  }
  if (!config.link || config.configurator) {
    return;
  }
  window.ijewel3dViewerMounted = true;
  const settings = config.settings || {};
  const data = configElement.dataset;
  const label = {
    open: data.labelOpen || 'View in 3D',
    short: data.labelShort || '3D',
    photo: data.labelPhoto || 'Photo',
    close: data.labelClose || 'Close 3D view',
    frame: data.labelFrame || 'Interactive 3D view of the product',
  };

  // The galleries of WooCommerce (classic template and Product Image Gallery block: .woocommerce-product-gallery;
  // the Product Gallery block), then common theme galleries.
  const GALLERY = '.woocommerce-product-gallery, .wp-block-woocommerce-product-gallery, .wc-block-product-gallery-large-image, .product-gallery, .product-images';
  // The main photo inside the gallery: the first big item in its visible area (a slider's current slide).
  const MEDIA = '.flex-active-slide, .woocommerce-product-gallery__image, .wc-block-product-gallery-large-image__image-element, .wc-block-woocommerce-product-gallery-large-image__image, li, figure';
  const phone = window.matchMedia('(max-width: ' + ((Number(settings.breakpoint) || 768) - 0.02) + 'px)');
  const icon = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2.8 20 7.2v9.6L12 21.2 4 16.8V7.2zM4 7.2l8 4.4 8-4.4M12 11.6v9.6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>';
  const visible = (element) => element.offsetWidth > 0 && element.offsetHeight > 0;

  let stage = null;
  let parked = false;
  let frame = null;
  let currentSrc = null;
  let fullscreen = false;
  let warm = false;
  let openButton = null;
  let historyEntry = false;
  let choice = '';
  let poll = 0;
  let framedFor = null;

  function isOpen() {
    return !!stage && !parked && !warm;
  }

  function findGallery() {
    for (const element of document.querySelectorAll(GALLERY)) {
      if (visible(element) && !element.closest('dialog, [role="dialog"], .ijv-stage')) {
        return element;
      }
    }
    return null;
  }

  function findMainPhoto(gallery) {
    const box = gallery.getBoundingClientRect();
    for (const item of gallery.querySelectorAll(MEDIA)) {
      const rect = item.getBoundingClientRect();
      const x = rect.left + rect.width / 2;
      const y = rect.top + rect.height / 2;
      if (rect.width >= box.width * 0.4 && rect.height >= 120 && x >= box.left && x <= box.right && y >= box.top && y <= box.bottom) {
        return item;
      }
    }
    return gallery;
  }

  // ---- The shopper's choice ----------------------------------------------------------------------------

  /** The product's form: WooCommerce's variation form, or the Add to Cart + Options block. */
  function formScope() {
    return document.querySelector('form.variations_form[data-product_id="' + config.product + '"]')
      || document.querySelector('form.variations_form')
      || document.querySelector('.wc-block-add-to-cart-with-options')
      || document.querySelector('form.cart');
  }

  /** [[field, value]] of the attribute fields: the classic selects, or the block's hidden inputs. */
  function fields() {
    const scope = formScope();
    if (!scope) {
      return [];
    }
    const out = [];
    const seen = new Set();
    scope.querySelectorAll('select[name^="attribute_"], input[name^="attribute_"]').forEach((element) => {
      if (seen.has(element.name) || (element.type === 'radio' && !element.checked)) {
        return;
      }
      seen.add(element.name);
      out.push([element.name, element.value]);
    });
    return out;
  }

  function srcNow() {
    return core.srcForChoice(config, fields());
  }

  // ---- The 3D's material panel → the product's options --------------------------------------------------

  // A material the shopper picks in the 3D's own panel (setting "Material panel"; the viewer posts `material:picked`)
  // selects the attribute value the jeweller matched to it, as a click there would: the variation, its price and the
  // cart follow the 3D.
  function selectValue(value) {
    const scope = formScope();
    if (!scope) {
      return;
    }
    const terms = config.attributes || {};
    const nameOf = (field, raw) => (terms[field] && Object.prototype.hasOwnProperty.call(terms[field], raw) ? terms[field][raw] : raw);
    for (const select of scope.querySelectorAll('select[name^="attribute_"]')) {
      const option = Array.prototype.find.call(select.options, (o) => o.value && String(nameOf(select.name, o.value)).trim().toLowerCase() === value);
      if (option) {
        if (select.value !== option.value) {
          select.value = option.value;
          select.dispatchEvent(new Event('change', { bubbles: true }));
        }
        return;
      }
    }
    // The Add to Cart + Options block: its pills and options name the value.
    const pill = Array.prototype.find.call(scope.querySelectorAll('[role="radio"], .wc-block-add-to-cart-with-options-variation-selector-attribute-options__pill, option'),
      (element) => String(element.textContent || element.value || '').trim().toLowerCase() === value);
    if (pill) {
      if (pill.tagName === 'OPTION') {
        pill.parentElement.value = pill.value;
        pill.parentElement.dispatchEvent(new Event('change', { bubbles: true }));
      } else {
        pill.click();
      }
    }
  }

  window.addEventListener('message', (event) => {
    const message = event.data;
    const current = stage && stage.querySelector('iframe');
    if (event.origin !== core.ORIGIN || !current || event.source !== current.contentWindow || !message || message.source !== 'ijewel'
      || message.v !== 2) {
      return;
    }
    if (message.event === 'model:loading') {
      talks = true;
      return;
    }
    if (message.event === 'model:loaded') {
      reveal();
      return;
    }
    if (message.event !== 'material:picked' || !message.data) {
      return;
    }
    const value = core.valueFor(config.mapping, message.data.variation, message.data.material);
    if (value) {
      selectValue(value);
    }
  });

  let checkScheduled = false;
  function scheduleCheck() {
    if (checkScheduled) {
      return;
    }
    checkScheduled = true;
    window.setTimeout(() => {
      checkScheduled = false;
      checkChoice();
    }, 0);
  }

  function checkChoice() {
    const now = JSON.stringify(fields());
    if (now === choice) {
      return;
    }
    choice = now;
    if (isOpen() || warm) {
      show(srcNow());
    }
  }

  // ---- The 3D view ---------------------------------------------------------------------------------------

  function makeFrame(src) {
    const element = document.createElement('iframe');
    element.src = src;
    element.title = label.frame;
    // camera: the 3D's Try On. allowfullscreen as well as allow's fullscreen: older Safari reads only the attribute.
    element.setAttribute('allow', 'autoplay; fullscreen; xr-spatial-tracking; web-share; camera');
    element.setAttribute('allowfullscreen', '');
    return element;
  }

  // A material change only replaces the fragment: the embed page gets a "hashchange" and switches the materials,
  // with no reload and no new history entry (location.replace() is allowed on a cross-origin frame).
  function show(src) {
    let how = core.navigation(currentSrc, src);
    if (how === 'none' || !src) {
      return;
    }
    if (how === 'hash') {
      try {
        frame.contentWindow.location.replace(src);
      } catch (error) {
        how = 'reload';
      }
    }
    if (how === 'reload') {
      const fresh = makeFrame(src);
      frame.replaceWith(fresh);
      frame = fresh;
      if (warm && settings.first) {
        revealLater(fresh);
      }
    }
    currentSrc = src;
  }

  function place() {
    if ((!isOpen() && !warm) || fullscreen) {
      return;
    }
    const gallery = findGallery();
    if (!gallery) {
      return;
    }
    const photo = findMainPhoto(gallery);
    copyFrame(photo);
    const rect = photo.getBoundingClientRect();
    if (rect.width > 0 && rect.height > 0) {
      stage.style.left = rect.left + 'px';
      stage.style.top = rect.top + 'px';
      stage.style.width = rect.width + 'px';
      stage.style.height = rect.height + 'px';
    }
  }

  // The theme's frame of the photo (border, radius), so the 3D looks like the photo it covers.
  function copyFrame(photo) {
    if (photo === framedFor) {
      return;
    }
    framedFor = photo;
    const box = photo.getBoundingClientRect();
    const covers = (node) => {
      const r = node.getBoundingClientRect();
      return r.width >= box.width * 0.9 && r.height >= box.height * 0.9;
    };
    let radius = '';
    for (const node of [photo].concat(Array.prototype.slice.call(photo.querySelectorAll('*'), 0, 24)).filter(covers)) {
      const style = window.getComputedStyle(node);
      if (parseFloat(style.borderTopLeftRadius) > 0) {
        radius = style.borderRadius;
        break;
      }
    }
    stage.style.borderRadius = radius;
  }

  let placeScheduled = false;
  function schedulePlace() {
    if (placeScheduled || (!isOpen() && !warm) || fullscreen) {
      return;
    }
    placeScheduled = true;
    window.requestAnimationFrame(() => {
      placeScheduled = false;
      place();
    });
  }

  function wantsFull() {
    return phone.matches || !findGallery();
  }

  function open(button) {
    const src = srcNow();
    if (isOpen() || !src) {
      return;
    }
    const wantFull = wantsFull();
    if (stage && fullscreen !== wantFull) {
      discard();
    }
    fullscreen = wantFull;
    const reused = !!stage;
    if (reused) {
      parked = false;
      if (warm) {
        warm = false;
        stage.classList.remove('ijv-stage--warm');
      }
      stage.hidden = false;
      show(src);
    } else {
      build(src);
    }
    finishOpen(button, src, reused);
  }

  // Loads the 3D before the click: over the photo, loaded but invisible (it draws no frames) and deaf to the mouse.
  // Not on phones, not when the browser asks for less data, and only once the page is idle. With "Show the 3D first" it
  // then takes the photo's place (reveal).
  function warmUp() {
    if (stage || !(settings.preload || settings.first) || phone.matches || !findGallery()) {
      return;
    }
    if (navigator.connection && navigator.connection.saveData) {
      return;
    }
    const src = srcNow();
    if (!src) {
      return;
    }
    fullscreen = false;
    build(src);
    warm = true;
    stage.classList.add('ijv-stage--warm');
    place();
    if (settings.first) {
      revealLater(frame);
    }
  }

  // The embed says "model:loading" as it starts and "model:loaded" once its 3D shows (the viewer's events since
  // IJ-1507): then only "model:loaded" shows it, and a 3D that fails to load never covers the photo. A viewer without
  // them says nothing: its 3D shows a while after its page has loaded, if that frame is still the one on the page.
  let talks = false;
  function revealLater(element) {
    element.addEventListener('load', () => window.setTimeout(() => {
      if (!talks && element === frame) {
        reveal();
      }
    }, REVEAL_FALLBACK_MS), { once: true });
  }

  const REVEAL_FALLBACK_MS = 6000;

  // "Show the 3D first": the 3D loaded behind the photo takes its place, as a click on "3D" would show it, without
  // moving the focus (the shopper did not ask). "Photo" goes back to the photo.
  function reveal() {
    if (!settings.first || !stage || !warm || fullscreen) {
      return;
    }
    warm = false;
    stage.classList.remove('ijv-stage--warm');
    finishOpen(null, currentSrc, true, true);
  }

  function scheduleWarmUp() {
    const start = () => {
      if (window.requestIdleCallback) {
        window.requestIdleCallback(warmUp, { timeout: 4000 });
      } else {
        window.setTimeout(warmUp, 1500);
      }
    };
    if (document.readyState === 'complete') {
      start();
    } else {
      window.addEventListener('load', start, { once: true });
    }
  }

  function build(src) {
    stage = document.createElement('div');
    stage.className = 'ijv-stage ' + (fullscreen ? 'ijv-stage--full' : 'ijv-stage--inline') + (settings.tryOnButton ? ' ijv-stage--tryon' : '');
    if (fullscreen) {
      stage.setAttribute('role', 'dialog');
      stage.setAttribute('aria-modal', 'true');
      stage.setAttribute('aria-label', label.frame);
    }
    frame = makeFrame(src);
    currentSrc = src;
    stage.appendChild(frame);
    if (settings.caption) {
      const caption = document.createElement('p');
      caption.className = 'ijv-caption';
      caption.textContent = settings.caption;
      stage.appendChild(caption);
    }
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'ijv-close';
    close.title = label.close;
    close.setAttribute('aria-label', label.close);
    close.textContent = fullscreen ? '×' : label.photo;
    stage.appendChild(close);
    document.body.appendChild(stage);
  }

  function finishOpen(button, src, reused, quiet) {
    if (fullscreen) {
      document.documentElement.classList.add('ijv-lock');
      // On phones the back button closes the 3D instead of leaving the product page.
      if (window.history && window.history.pushState) {
        window.history.pushState({ ijewel3d: true }, '');
        historyEntry = true;
      }
    } else {
      place();
      document.documentElement.classList.add('ijv-inline');
    }
    openButton = button;
    document.querySelectorAll('.ijv-open').forEach((element) => {
      element.hidden = true;
    });
    if (!quiet) {
      stage.querySelector('.ijv-close').focus({ preventScroll: true });
    }
    // A theme that changes the choice without an event is still followed.
    poll = window.setInterval(checkChoice, 500);
    document.dispatchEvent(new CustomEvent('ijewel3d:open', { detail: { src: src, fullscreen: fullscreen, reused: reused, first: !!quiet } }));
  }

  // Hides the 3D. The iframe stays loaded, so the next "3D" shows it at once. `drop` removes it.
  function closeStage(fromHistory, drop, keepFocus) {
    if (!isOpen()) {
      if (drop) {
        discard();
      }
      return;
    }
    parked = true;
    stage.hidden = true;
    framedFor = null;
    window.clearInterval(poll);
    document.documentElement.classList.remove('ijv-lock', 'ijv-inline');
    if (historyEntry && !fromHistory) {
      historyEntry = false;
      window.history.back();
    }
    historyEntry = false;
    const src = srcNow();
    document.querySelectorAll('.ijv-open').forEach((element) => {
      element.hidden = !src;
    });
    const button = openButton && openButton.isConnected ? openButton : document.querySelector('.ijv-open');
    if (button && !button.hidden && !keepFocus) {
      button.focus({ preventScroll: true });
    }
    document.dispatchEvent(new CustomEvent('ijewel3d:close'));
    if (drop) {
      discard();
    }
  }

  function discard() {
    if (stage) {
      stage.remove();
    }
    stage = null;
    frame = null;
    currentSrc = null;
    parked = false;
    warm = false;
  }

  // Idempotent: also runs after the theme replaces the gallery.
  function mount() {
    const gallery = findGallery();
    if (!gallery || gallery.querySelector('.ijv-open')) {
      return !!gallery;
    }
    if (window.getComputedStyle(gallery).position === 'static') {
      gallery.classList.add('ijv-host');
    }
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'ijv-open';
    button.title = label.open;
    button.setAttribute('aria-label', label.open);
    button.innerHTML = icon;
    const text = document.createElement('span');
    text.textContent = label.short;
    button.appendChild(text);
    button.hidden = isOpen() || !srcNow();
    gallery.appendChild(button);
    return true;
  }

  // ---- Events ----------------------------------------------------------------------------------------------

  choice = JSON.stringify(fields());
  scheduleWarmUp();

  // Capture: the gallery's own click handlers (zoom, slider, lightbox) never see these.
  document.addEventListener('click', (event) => {
    const target = event.target instanceof Element ? event.target : null;
    if (!target) {
      return;
    }
    const button = target.closest('.ijv-open');
    if (button) {
      event.preventDefault();
      event.stopPropagation();
      open(button);
      return;
    }
    if (target.closest('.ijv-close')) {
      event.preventDefault();
      event.stopPropagation();
      closeStage(false);
      return;
    }
    // A thumbnail of the gallery returns to the photos; the theme still gets the click.
    if (isOpen() && !fullscreen && !stage.contains(target)) {
      const gallery = findGallery();
      if (gallery && gallery.contains(target)) {
        closeStage(false, false, true);
      }
    }
    // The Add to Cart + Options block changes its fields after a click on a pill.
    if (target.closest('.wc-block-add-to-cart-with-options')) {
      window.setTimeout(scheduleCheck, 50);
    }
  }, true);

  document.addEventListener('keydown', (event) => {
    if (isOpen() && (event.key === 'Escape' || event.key === 'Esc')) {
      closeStage(false);
    }
  });

  document.addEventListener('change', scheduleCheck, true);
  // WooCommerce's variation form (jQuery events; also when it loads the variations by AJAX).
  if (window.jQuery) {
    window.jQuery(document).on('found_variation reset_data woocommerce_variation_has_changed', 'form.variations_form', scheduleCheck);
  }
  window.addEventListener('popstate', () => {
    if (isOpen() && historyEntry) {
      historyEntry = false;
      closeStage(true);
    }
  });
  document.addEventListener('scroll', schedulePlace, { capture: true, passive: true });
  window.addEventListener('resize', schedulePlace);
  phone.addEventListener('change', () => {
    if (stage && fullscreen !== wantsFull()) {
      closeStage(false, true);
    }
  });

  let mutationScheduled = false;
  new MutationObserver((records) => {
    if (mutationScheduled || records.every((record) => stage && stage.contains(record.target))) {
      return;
    }
    mutationScheduled = true;
    window.requestAnimationFrame(() => {
      mutationScheduled = false;
      mount();
      checkChoice();
      place();
    });
  }).observe(document.body, { childList: true, subtree: true });

  if (!mount() && window.console) {
    window.console.info('[iJewel 3D] No product gallery found on this page.');
  }
})();
