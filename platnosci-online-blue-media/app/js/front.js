/**
 * Single source of truth for gateway IDs on the JS side — localized from the
 * Blue_Media_Gateway::*_CHANNEL PHP constants (see Checkout_Script_Registrar).
 */
function getAutopayChannelId(key) {
  return typeof autopayChannelIds !== 'undefined' ? autopayChannelIds[key] : undefined;
}

/**
 * Delay (ms) before re-checking payment-method-switch state, driven by the
 * admin "compatibility_with_live_update_checkout" option — localized once via
 * Checkout_Script_Registrar, read fresh on every use (no per-render inline
 * <script> needed just to carry this one config value).
 */
function getBmTimerValue() {
  return typeof autopayCheckoutConfig !== 'undefined' ? autopayCheckoutConfig.updateCheckoutTimerMs : 0;
}

function addCurrentClass(el) {
  const current_payment_block = el.closest('#payment');
  const groupGrid = current_payment_block.querySelector('.atp-group__grid');
  const groupTrigger = current_payment_block.querySelector('.atp-group__trigger');

  // Grid open/closed state depends ONLY on which radio the browser just made
  // :checked -- never on that radio's current value. Earlier this also required
  // value === '', which meant returning to an already-chosen bank (trigger's value
  // carries that bank's id, set by selectBankTile()) skipped re-opening the grid
  // entirely -- a real bug (switch to another channel, then back to "Przelew
  // internetowy", and the grid/tiles stayed collapsed even though the trigger was
  // checked again).
  // No aria-expanded/aria-controls on this radio: role="radio" doesn't support
  // them per the ARIA spec (axe: "aria-* attributes do not match their roles") --
  // dropped rather than moved elsewhere, since the expand/collapse state is
  // already implied by this same radio's native :checked, exactly like every
  // other channel's detail-reveal-on-select (none of which expose an expanded
  // state either).
  if (el === groupTrigger) {
    if (groupGrid) {
      groupGrid.classList.add('atp-group__grid--expanded');
    }
  } else {
    if (groupGrid) {
      groupGrid.classList.remove('atp-group__grid--expanded');
    }
  }

  // Derived purely from which radio is actually :checked and carries a real
  // (non-empty) value -- robust whether the user picked a top-level channel or a
  // bank tile (which writes its gatewayID onto this same trigger radio, see
  // selectBankTile()). The browser already natively unchecked whatever was
  // previously selected (same radiogroup) -- no 'change' fires on that element, so
  // this pass is also what clears its "selected" class.
  current_payment_block.querySelectorAll('.atp-channel__radio').forEach((radio) => {
    const item = radio.closest('.atp-channel');
    if (!item) {
      return;
    }
    item.classList.toggle('atp-channel--selected', radio.checked && radio.value !== '');
  });

  setTimeout(function() {
    if (isGpaySelected()) {
      BmDeactivateNewOrderButton()
    } else {
      const checkedRadio = current_payment_block.querySelector('.atp-channel__radio:checked');
      if (checkedRadio && checkedRadio.value !== '') {
        BmActivateNewOrderButton();
      } else {
        BmDeactivateNewOrderButton();
      }
    }
  }, 10);
}

/**
 * Select a bank tile inside the "Przelew internetowy" grid. Tiles are plain
 * buttons, not radios (banks are "an option under an option", not on the same
 * checkout level as top-level channels) -- selecting one writes the bank's
 * gatewayID onto the group's own disclosure radio (the one real radiogroup
 * member) and dispatches a native 'change' event so the existing
 * onchange="addCurrentClass(this)" wiring picks it up exactly like any other
 * channel selection, with zero changes to process_payment()'s $_POST contract.
 */
function selectBankTile(tile) {
  const grid = tile.closest('.atp-group__grid');
  const groupTrigger = tile.closest('#payment').querySelector('.atp-group__trigger');
  if (!groupTrigger) {
    return;
  }

  if (grid) {
    grid.querySelectorAll('.atp-bank').forEach((t) => {
      t.setAttribute('aria-pressed', 'false');
      t.classList.remove('atp-bank--selected');
    });
  }
  tile.setAttribute('aria-pressed', 'true');
  tile.classList.add('atp-bank--selected');

  groupTrigger.value = tile.dataset.gatewayId;
  groupTrigger.checked = true;
  groupTrigger.dispatchEvent(new Event('change', { bubbles: true }));
}

function checkAndUpdateButton() {
  if (isGpaySelected() && !bm_global_gpay_can_continue) {
    BmDeactivateNewOrderButton()
  } else {
    const placeOrderBtn = document.querySelector('#place_order');
    if (placeOrderBtn) {
      // The bank-group disclosure radio is part of the native radiogroup (see
      // AP-180-6) but is only a real payment choice once its value carries a real
      // bank gatewayID (set by selectBankTile()) -- an empty value means "panel
      // open, no bank chosen yet" and must not enable Place Order.
      const checkedRadio = document.querySelector('input[name="bm-payment-channel"]:checked');
      const anyPaymentSelected = !!checkedRadio && checkedRadio.value !== '';

      if (anyPaymentSelected) {
        const gpayRadio = document.querySelector('#atp-channel-' + getAutopayChannelId('GPAY'));
        if (!gpayRadio || !gpayRadio.checked) {
          BmActivateNewOrderButton();
        }
      }
    }
  }
}

var bm_global_timer = null;
var bm_global_gpay_can_continue = false;
var bm_checkout_locked_by = '';

// Selection state preserved across update_checkout AJAX (WC replaces the whole
// payment box HTML, which loses both the radiogroup's :checked state and the
// bank grid's open/closed state unless explicitly snapshotted/restored here).
var bm_global_channel_selection_state = { expanded: false, checkedValue: null };

function isGpaySelected() {
  // Redirect mode — treat GPay as a regular payment channel
  if ( typeof autopayGpay === 'undefined' || autopayGpay.gpayType !== 'without_redirect' ) {
    return false;
  }

  const gpayRadio = document.querySelector('#atp-channel-' + getAutopayChannelId('GPAY'));
  if (!gpayRadio) return false;
  if (gpayRadio.checked) return true;
  const gpayItem = gpayRadio.closest('.atp-channel');
  if (gpayItem && gpayItem.classList.contains('atp-channel--selected')) return true;
  return false;
}

/**
 * Gateway 1500 + classic iframe card widget: block "Place order" until the widget reports valid fields.
 * Set by templates/card_widget.php as window.__bmAutopayCardWidgetValid (true when Autopay iframe is valid).
 */
function isAutopayCardWidgetChannelBlockingPlaceOrder() {
  const pm = document.querySelector('input[name="payment_method"]:checked');
  const ch = document.querySelector('input[name="bm-payment-channel"]:checked');
  if (!pm || pm.value !== 'bluemedia' || !ch || String(ch.value) !== String(getAutopayChannelId('CARD'))) {
    return false;
  }
  return window.__bmAutopayCardWidgetValid !== true;
}

function BmHideNewOrderButton() {

  const placeOrderBtn = document.querySelector('#place_order');
  if (placeOrderBtn) {
    placeOrderBtn.style.setProperty('display', 'none', 'important');
    placeOrderBtn.style.setProperty('visibility', 'hidden', 'important');
    jQuery(placeOrderBtn).prop("disabled", true);
  }
}

jQuery(document).ready(function () {
  checkAndUpdateButton();

  // Show/hide the whole Autopay payment box when the customer switches payment
  // methods. Registered ONCE here, delegated from `document` -- unlike the old
  // per-render inline <script> this used to live in (re-emitted, and its own
  // click handler re-NESTED fresh jQuery .on() bindings, on every single click),
  // this survives WooCommerce's update_checkout AJAX swap of #payment for free
  // (CHECKOUT-REWRITE CR-3).
  clearTimeout(bm_global_timer);
  if (jQuery('#payment_method_bluemedia').is(':checked')) {
    BmDeactivateNewOrderButton();
  }
  blueMediaRadioHide();
  bm_global_timer = setTimeout(function () {
    blueMediaRadioTest();
  }, getBmTimerValue());

  jQuery(document).on('click touchstart', "input[name='payment_method']", function () {
    var radioButtons = jQuery("input[name='payment_method']");
    for (var i = 0; i < radioButtons.length; i++) {
      if (!radioButtons[i].checked || radioButtons[i].id === "payment_method_bluemedia") {
        continue;
      }
      BmActivateNewOrderButton();
    }

    clearTimeout(bm_global_timer);
    bm_global_timer = setTimeout(function () {
      blueMediaRadioTest();
    }, getBmTimerValue());
  });

  jQuery(document).on('click', "input[id='payment_method_bluemedia']", function () {
    jQuery(".payment_box").find("input[type='radio']").prop("checked", false);
    jQuery(".payment_box").find("li").removeClass("selected");
    BmDeactivateNewOrderButton();
  });

  jQuery(document).on('click', '#payment_method_bluemedia', function () {
    clearTimeout(bm_global_timer);
    bm_global_timer = setTimeout(function () {
      blueMediaRadioShow();
    }, getBmTimerValue());
  });

  jQuery(document).on('click', 'ul.wc_payment_methods > li.wc_payment_method:not(.payment_method_bluemedia)', function () {
    blueMediaRadioHide();
  });

  jQuery(document).on('change', 'input[name="bm-payment-channel"]', function() {
    setTimeout(function() {
      checkAndUpdateButton();
    }, 10);
  });

  setInterval(function() {
    checkAndUpdateButton();
  }, 100);
  jQuery('body').on('update_checkout', function () {
    // Capture selection before WC replaces the payment HTML.
    (function captureSelectionSnapshot() {
      // Expanded state now read from the grid's own visual class, not an
      // aria-expanded attribute -- that attribute was removed from the trigger
      // radio (role="radio" doesn't support it, see addCurrentClass()).
      const grid = document.querySelector('.atp-group__grid');
      const checkedRadio = document.querySelector('input[name="bm-payment-channel"]:checked');

      bm_global_channel_selection_state.expanded = !!(grid && grid.classList.contains('atp-group__grid--expanded'));
      bm_global_channel_selection_state.checkedValue = checkedRadio ? checkedRadio.value : null;
    })();

    setTimeout(function() {
      checkAndUpdateButton();
    }, 50);
  });

  // Restore selection after WC re-renders the payment HTML.
  // 'updated_checkout' fires AFTER fragments are injected.
  jQuery('body').on('updated_checkout', function () {
    const state = bm_global_channel_selection_state;
    const trigger = document.querySelector('.atp-group__trigger');
    const grid = document.querySelector('.atp-group__grid');

    if (state.expanded && trigger && grid) {
      grid.classList.add('atp-group__grid--expanded');
    }

    // '' (trigger open, no bank picked yet) is a valid, distinct snapshot value --
    // checking `state.checkedValue` alone would treat it as falsy and skip
    // restoring the trigger's own :checked state, so compare to null explicitly.
    if (state.checkedValue !== null && state.checkedValue !== undefined) {
      // Was the restored value a specific bank tile inside the grid?
      const matchingTile = state.checkedValue !== '' && grid
        ? grid.querySelector('.atp-bank[data-gateway-id="' + state.checkedValue + '"]')
        : null;
      if (matchingTile) {
        matchingTile.setAttribute('aria-pressed', 'true');
        matchingTile.classList.add('atp-bank--selected');
        if (trigger) {
          trigger.value = state.checkedValue;
          trigger.checked = true;
        }
      } else if (state.checkedValue === '' && trigger) {
        trigger.checked = true;
      } else {
        const matchingRadio = document.querySelector('input[name="bm-payment-channel"][value="' + state.checkedValue + '"]');
        if (matchingRadio) {
          matchingRadio.checked = true;
        }
      }
    }

    // Reapply 'selected' class to whichever channel ended up :checked -- WC's
    // freshly server-rendered fragment never has `checked` pre-set, only what we
    // just restored above (or what the browser itself kept, if anything).
    document.querySelectorAll('.atp-channel__radio').forEach(function (radio) {
      const item = radio.closest('.atp-channel');
      if (item) {
        item.classList.toggle('atp-channel--selected', radio.checked && radio.value !== '');
      }
    });

    // WC's own checkout.js fires this exact 'init_checkout' -> 'update_checkout'
    // -> 'updated_checkout' cycle unconditionally on every checkout page load
    // (not just on user-driven updates), replacing #payment with fresh server
    // HTML and re-running its own init_payment_methods() in between -- which
    // can leave this nested box's inline display out of sync with whichever
    // gateway radio actually ended up :checked (a race against the show/hide
    // calls elsewhere in this file, reported bug: on first load the box stayed
    // collapsed until the customer switched methods and back). Re-assert
    // visibility here, unconditionally, once the swap has fully settled --
    // both helpers are idempotent no-ops if already in the right state.
    blueMediaRadioHide();
    blueMediaRadioTest();

    checkAndUpdateButton();
  });

  // Reset Autopay box state when the customer leaves the gateway,
  // so coming back starts with a clean state.
  jQuery(document).on('change', 'input[name="payment_method"]', function () {
    if (this.value === 'bluemedia') {
      return;
    }
    bm_global_channel_selection_state = { expanded: false, checkedValue: null };
    document.querySelectorAll('input[name="bm-payment-channel"]').forEach(function (radio) {
      radio.checked = false;
    });
    const trigger = document.querySelector('.atp-group__trigger');
    if (trigger) {
      trigger.value = '';
    }
    document.querySelectorAll('.atp-group__grid').forEach(function (el) {
      el.classList.remove('atp-group__grid--expanded');
    });
    document.querySelectorAll('.atp-bank').forEach(function (tile) {
      tile.setAttribute('aria-pressed', 'false');
      tile.classList.remove('atp-bank--selected');
    });
    document.querySelectorAll('.atp-channel.atp-channel--selected').forEach(function (el) {
      el.classList.remove('atp-channel--selected');
    });
  });

  if (typeof window.blueMedia !== 'undefined') {
    if (typeof blue_media_ga4_tasks !== 'undefined' && typeof blueMedia.ga4TrackingId !== 'undefined') {
      window.dataLayer = window.dataLayer || [];


      function gtag() {
        dataLayer.push(arguments);
      }

      gtag('js', new Date());
      gtag('config', blueMedia.ga4TrackingId);
      let events = JSON.parse(blue_media_ga4_tasks)[0].events;

      events.forEach((event) => {
        gtag('event', event.name,
          {
            'items': event.params.items
          }
        )
      });
    }
  }
})

function blueMediaRadioShow() {
  jQuery('.payment_box.payment_method_bluemedia .payment_box.payment_method_bacs').css('display', 'block');

}

function blueMediaRadioHide() {
  jQuery('.payment_box.payment_method_bluemedia .payment_box.payment_method_bacs').css('display', 'none');
};

function blueMediaRadioTest() {
  if (jQuery('#payment_method_bluemedia').is(':checked')) {
    blueMediaRadioShow();
  }
};

document.addEventListener('click', function (e) {
  e = e || window.event;
  var target = e.target || e.srcElement;

  if (target.type === 'radio' && target.name === 'bm-payment-channel') {
    setTimeout(function() {
      checkAndUpdateButton();
    }, 10);
    return;
  }

  const tile = target.closest ? target.closest('.atp-bank') : null;
  if (tile) {
    selectBankTile(tile);
  }
});

// Arrow-key convenience within the bank grid -- plain <button> tiles are already
// each independently reachable via Tab (no roving-tabindex needed, so there is no
// risk of a focus trap); this just lets arrow keys move focus between them too.
document.addEventListener('keydown', function (e) {
  const target = e.target;
  if (!target.classList || !target.classList.contains('atp-bank')) {
    return;
  }
  const grid = target.closest('.atp-group__grid');
  if (!grid) {
    return;
  }
  const tiles = Array.from(grid.querySelectorAll('.atp-bank'));
  const idx = tiles.indexOf(target);
  let nextIdx = null;
  if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
    nextIdx = (idx + 1) % tiles.length;
  } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
    nextIdx = (idx - 1 + tiles.length) % tiles.length;
  }
  if (nextIdx !== null) {
    e.preventDefault();
    tiles[nextIdx].focus();
  }
});

function BmDeactivateNewOrderButton() {
  const placeOrderBtn = document.querySelector('#place_order');
  if (placeOrderBtn && !placeOrderBtn.disabled) {
    jQuery(placeOrderBtn).prop('disabled', true);
  }
}

function BmActivateNewOrderButton() {
  if (isGpaySelected()) {
    return
  }
  if (isAutopayCardWidgetChannelBlockingPlaceOrder()) {
    BmDeactivateNewOrderButton();
    return;
  }
  const placeOrderBtn = document.querySelector('#place_order');
  if (placeOrderBtn) {
    placeOrderBtn.style.setProperty('display', '', 'important');
    placeOrderBtn.style.setProperty('visibility', '', 'important');
    placeOrderBtn.style.removeProperty('display');
    placeOrderBtn.style.removeProperty('visibility');
    jQuery(placeOrderBtn).show().prop("disabled", false);
  }
}

/** Exposed for templates/card_widget.php (strict IIFE); safe no-op if missing. */
window.checkAndUpdateButton = checkAndUpdateButton;
