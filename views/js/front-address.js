/**
 * GLOBINARY AWB - front-office address helpers (checkout + My account > Addresses).
 *
 * 1. Localitate picker: once a județ is chosen, the city field becomes a searchable combobox over the
 *    DPD nomenclator of that county. Picking fills the city in DPD spelling, the postcode (when the
 *    locality has a single one) and a hidden DPD site id. The locality must come from the list: the
 *    form is not submitted otherwise, and the server rejects it too.
 * 2. Phone: spaces / dots / dashes are removed, +40 / 0040 becomes 0, and the number must have
 *    10 digits starting with 0. The server enforces the same rule.
 *
 * Both are switched on separately in the module settings (Front office tab); `gawbFo` comes from
 * Media::addJsDef. The address form is re-rendered by ajax in the checkout, so init is idempotent and
 * runs again on prestashop's `updatedAddressForm` event.
 */
(function () {
  'use strict';

  var cfg = window.gawbFo;
  if (!cfg) {
    return;
  }
  var t = cfg.i18n || {};
  var cache = {};
  var uid = 0;

  function norm(s) {
    return String(s || '')
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, ' ')
      .trim();
  }

  function stripPrefix(s) {
    return s.replace(/^(com|comuna|loc|localitatea|oras|orasul|mun|municipiul|sat|satul|sector|sectorul)\s+/, '');
  }

  function onReady(fn) {
    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', fn);
    } else {
      fn();
    }
  }

  function showError(input, cls, message, kind) {
    var column = input.closest('.js-input-column') || input.parentNode;
    var box = column.querySelector('.' + cls);
    if (!message) {
      if (box) {
        box.parentNode.removeChild(box);
      }
      input.removeAttribute('aria-invalid');
      return;
    }
    if (!box) {
      box = document.createElement('div');
      box.className = cls + ' gawb-fo-msg';
      box.id = cls + '-' + (++uid);
      box.setAttribute('role', kind === 'error' ? 'alert' : 'status');
      column.appendChild(box);
      input.setAttribute('aria-describedby', box.id);
    }
    box.className = cls + ' gawb-fo-msg gawb-fo-msg--' + (kind || 'info');
    box.textContent = message;
    if (kind === 'error') {
      input.setAttribute('aria-invalid', 'true');
    } else {
      input.removeAttribute('aria-invalid');
    }
  }

  /* ---------------------------------------------------------------- */
  /*  Phone                                                            */
  /* ---------------------------------------------------------------- */

  function normalizePhone(value) {
    var digits = String(value || '').replace(/\D+/g, '');
    if (digits.indexOf('0040') === 0) {
      digits = '0' + digits.slice(4);
    } else if (digits.indexOf('40') === 0 && digits.length === 11) {
      digits = '0' + digits.slice(2);
    }
    return digits;
  }

  function isValidPhone(value) {
    return /^0\d{9}$/.test(value);
  }

  /** Normalises the field; returns false (and shows the error) when it is filled in but invalid. */
  function checkPhone(input) {
    var raw = input.value;
    if (raw.trim() === '') {
      showError(input, 'gawb-fo-phone-error', '');
      return true;
    }
    var value = normalizePhone(raw);
    if (value !== raw) {
      input.value = value;
    }
    var ok = isValidPhone(value);
    showError(input, 'gawb-fo-phone-error', ok ? '' : t.phoneInvalid, 'error');
    return ok;
  }

  function initPhone(form) {
    var inputs = form.querySelectorAll('input[name="phone"], input[name="phone_mobile"]');
    Array.prototype.forEach.call(inputs, function (input) {
      if (input.dataset.gawbPhone) {
        return;
      }
      input.dataset.gawbPhone = '1';
      input.setAttribute('inputmode', 'tel');
      input.setAttribute('autocomplete', 'tel-national');
      input.addEventListener('input', function () {
        // Keep only what can be part of a phone number while typing; spaces vanish on blur.
        var cleaned = input.value.replace(/[^\d\s+().\-]/g, '');
        if (cleaned !== input.value) {
          input.value = cleaned;
        }
        if (input.getAttribute('aria-invalid') && isValidPhone(normalizePhone(input.value))) {
          showError(input, 'gawb-fo-phone-error', '');
        }
      });
      input.addEventListener('blur', function () {
        checkPhone(input);
      });
    });
  }

  /* ---------------------------------------------------------------- */
  /*  Localitate combobox                                              */
  /* ---------------------------------------------------------------- */

  function loadLocalities(idState) {
    if (!cache[idState]) {
      var url = cfg.url + (cfg.url.indexOf('?') === -1 ? '?' : '&') + 'id_state=' + encodeURIComponent(idState);
      cache[idState] = fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) {
          if (!r.ok) {
            throw new Error('HTTP ' + r.status);
          }
          return r.json();
        })
        .then(function (data) {
          return (data && data.ok && data.items ? data.items : []).map(function (it) {
            var key = norm(it[1]);
            return {
              id: String(it[0]),
              name: it[1],
              municipality: it[2],
              postcode: it[3],
              town: !!it[4],
              key: key,
              words: key.split(' ')
            };
          }).sort(function (a, b) {
            return a.key.localeCompare(b.key) || String(a.municipality).localeCompare(String(b.municipality));
          });
        })
        .catch(function (e) {
          delete cache[idState];
          throw e;
        });
    }
    return cache[idState];
  }

  function Picker(form) {
    this.form = form;
    this.city = form.querySelector('input[name="city"]');
    this.state = form.querySelector('select[name="id_state"]');
    this.country = form.querySelector('[name="id_country"]');
    this.postcode = form.querySelector('input[name="postcode"]');
    this.site = form.querySelector('input[name="' + cfg.siteField + '"]');
    this.items = null;
    this.loadedState = null;
    this.matches = [];
    this.active = -1;
    this.pickedState = this.site && this.site.value ? this.state.value : null;
    this.build();
    this.bind();
    this.refresh(true);
  }

  Picker.prototype.isRomania = function () {
    return !this.country || !cfg.countryId || String(this.country.value) === String(cfg.countryId);
  };

  Picker.prototype.build = function () {
    var id = 'gawb-fo-city-list-' + (++uid);
    var column = this.city.closest('.js-input-column') || this.city.parentNode;
    column.classList.add('gawb-fo-combo');
    this.list = document.createElement('ul');
    this.list.id = id;
    this.list.className = 'gawb-fo-list';
    this.list.setAttribute('role', 'listbox');
    this.list.hidden = true;
    this.city.insertAdjacentElement('afterend', this.list);
    this.live = document.createElement('div');
    this.live.className = 'gawb-fo-sr';
    this.live.setAttribute('aria-live', 'polite');
    column.appendChild(this.live);

    this.city.setAttribute('role', 'combobox');
    this.city.setAttribute('aria-autocomplete', 'list');
    this.city.setAttribute('aria-expanded', 'false');
    this.city.setAttribute('aria-controls', id);
    this.city.setAttribute('autocomplete', 'off');
    this.city.setAttribute('spellcheck', 'false');
  };

  Picker.prototype.bind = function () {
    var self = this;
    this.state.addEventListener('change', function () {
      self.refresh(false);
    });
    if (this.country) {
      this.country.addEventListener('change', function () {
        self.refresh(false);
      });
    }
    this.city.addEventListener('input', function () {
      self.setSite('');
      self.message('');
      self.open();
    });
    this.city.addEventListener('focus', function () {
      if (self.isRomania()) {
        self.open(true);
      }
    });
    // The field keeps focus after a pick, so a second click has to reopen the list.
    this.city.addEventListener('click', function () {
      if (self.list.hidden && self.isRomania()) {
        self.open(true);
      }
    });
    this.city.addEventListener('keydown', function (e) {
      self.onKey(e);
    });
    this.city.addEventListener('blur', function () {
      // Let a click on an option land first.
      setTimeout(function () {
        self.close();
        self.settle(false);
      }, 150);
    });
    // mousedown keeps focus in the input, so blur does not close the list before the click.
    this.list.addEventListener('mousedown', function (e) {
      e.preventDefault();
    });
    this.list.addEventListener('click', function (e) {
      var li = e.target.closest('li[data-index]');
      if (li) {
        self.pick(self.matches[+li.dataset.index]);
      }
    });
  };

  Picker.prototype.setSite = function (id) {
    if (this.site) {
      this.site.value = id;
    }
    this.pickedState = id ? this.state.value : null;
  };

  Picker.prototype.message = function (text, kind) {
    showError(this.city, 'gawb-fo-city-msg', text, kind);
  };

  /** County (or country) changed, or first run: (re)load that county's localities. */
  Picker.prototype.refresh = function (initial) {
    var self = this;
    var idState = this.state.value;
    this.close();

    if (!this.isRomania() || !idState) {
      this.items = null;
      this.loadedState = null;
      if (!initial) {
        this.setSite('');
      }
      this.city.setAttribute('placeholder', this.isRomania() ? (t.chooseCounty || '') : '');
      return;
    }
    if (!initial && this.pickedState && this.pickedState !== idState) {
      // The locality picked before belongs to another county; so does its postcode.
      var siteId = this.site ? this.site.value : '';
      var prev = (this.items || []).filter(function (it) { return it.id === siteId; })[0];
      if (prev && prev.postcode && this.postcode && this.postcode.value === prev.postcode) {
        this.postcode.value = '';
      }
      this.city.value = '';
      this.setSite('');
    }
    if (!initial && this.postcode && this.autoPostcode && this.postcode.value === this.autoPostcode) {
      // A postcode we filled in for the previous county's locality.
      this.postcode.value = '';
      this.autoPostcode = '';
    }
    this.city.setAttribute('placeholder', t.loading || '');
    this.items = null;
    this.loadedState = idState;

    loadLocalities(idState).then(function (items) {
      if (self.loadedState !== idState) {
        return;
      }
      self.items = items.length ? items : null;
      self.city.setAttribute('placeholder', self.items ? (t.hint || '') : '');
      if (!self.items) {
        return;
      }
      if (document.activeElement === self.city) {
        self.open(true);
      } else {
        self.settle(true);
      }
    }).catch(function () {
      // Endpoint unavailable: the field simply stays a plain text input.
      if (self.loadedState === idState) {
        self.items = null;
        self.city.setAttribute('placeholder', '');
      }
    });
  };

  Picker.prototype.search = function (query) {
    var q = norm(query);
    var qs = stripPrefix(q);
    var items = this.items || [];
    if (!qs) {
      // Empty query: the whole county, A-Z, for customers who would rather scroll than type.
      return items.slice();
    }
    var scored = [];
    for (var i = 0; i < items.length; i++) {
      var it = items[i];
      var score = -1;
      if (it.key === qs) {
        score = 0;
      } else if (it.key.indexOf(qs) === 0) {
        score = 1;
      } else if (it.words.some(function (w) { return w.indexOf(qs) === 0; })) {
        score = 2;
      } else if (it.key.indexOf(qs) !== -1) {
        score = 3;
      } else if (qs.split(' ').every(function (q) { return it.words.some(function (w) { return w.indexOf(q) === 0; }); })) {
        score = 3;
      } else if (norm(it.municipality).indexOf(qs) !== -1) {
        score = 4;
      }
      if (score >= 0) {
        scored.push([score * 2 + (it.town ? 0 : 1), it]);
      }
    }
    scored.sort(function (a, b) {
      return a[0] - b[0] || a[1].key.localeCompare(b[1].key);
    });
    return scored.map(function (s) { return s[1]; });
  };

  /** The locality already picked and still shown in the field, if any. */
  Picker.prototype.pickedItem = function () {
    var id = this.site ? this.site.value : '';
    var key = stripPrefix(norm(this.city.value));
    return (this.items || []).filter(function (it) { return it.id === id && it.key === key; })[0] || null;
  };

  /** `browse`: opened by focus or click (not by typing), so never leave the customer without a list. */
  Picker.prototype.open = function (browse) {
    if (!this.isRomania()) {
      return;
    }
    if (!this.state.value) {
      this.render([], t.chooseCounty);
      return;
    }
    if (!this.items) {
      this.close();
      return;
    }
    // After a pick, show the whole county again (scrolled to the pick), not just that one name.
    this.matches = this.search(this.pickedItem() ? '' : this.city.value);
    if (!this.matches.length && (browse || this.items.length === 1)) {
      // Single-locality county (Bucuresti): "Sector 3" etc. is fine, offer the locality anyway.
      this.matches = this.items.slice();
    }
    this.render(this.matches, this.matches.length ? '' : t.noMatch);
  };

  Picker.prototype.render = function (matches, emptyText) {
    var list = this.list;
    list.innerHTML = '';
    this.active = -1;
    if (!matches.length) {
      if (!emptyText) {
        this.close();
        return;
      }
      var li = document.createElement('li');
      li.className = 'gawb-fo-empty';
      li.setAttribute('role', 'option');
      li.setAttribute('aria-disabled', 'true');
      li.textContent = emptyText;
      list.appendChild(li);
    }
    var self = this;
    matches.forEach(function (it, i) {
      var li = document.createElement('li');
      li.id = list.id + '-' + i;
      li.dataset.index = i;
      li.setAttribute('role', 'option');
      li.setAttribute('aria-selected', 'false');
      var name = document.createElement('span');
      name.className = 'gawb-fo-name';
      name.textContent = it.name;
      li.appendChild(name);
      var extra = [];
      if (it.municipality && norm(it.municipality) !== it.key) {
        extra.push(it.municipality);
      }
      if (it.postcode) {
        extra.push(it.postcode);
      }
      if (extra.length) {
        var small = document.createElement('span');
        small.className = 'gawb-fo-extra';
        small.textContent = extra.join(' · ');
        li.appendChild(small);
      }
      if (self.site && self.site.value === it.id) {
        li.setAttribute('aria-selected', 'true');
      }
      list.appendChild(li);
    });
    list.hidden = false;
    this.city.setAttribute('aria-expanded', 'true');
    var selected = list.querySelector('li[aria-selected="true"]');
    if (selected) {
      this.active = +selected.dataset.index;
      selected.classList.add('is-active');
      this.city.setAttribute('aria-activedescendant', selected.id);
    }
    list.scrollTop = selected ? Math.max(0, selected.offsetTop - selected.offsetHeight) : 0;
    if (matches.length) {
      this.live.textContent = (t.results || '%d').replace('%d', matches.length);
    }
  };

  Picker.prototype.close = function () {
    this.list.hidden = true;
    this.active = -1;
    this.city.setAttribute('aria-expanded', 'false');
    this.city.removeAttribute('aria-activedescendant');
  };

  Picker.prototype.highlight = function (index) {
    var options = this.list.querySelectorAll('li[data-index]');
    if (!options.length) {
      return;
    }
    if (index < 0) {
      index = options.length - 1;
    }
    if (index >= options.length) {
      index = 0;
    }
    if (this.active >= 0 && options[this.active]) {
      options[this.active].classList.remove('is-active');
    }
    this.active = index;
    var li = options[index];
    li.classList.add('is-active');
    this.city.setAttribute('aria-activedescendant', li.id);
    li.scrollIntoView({ block: 'nearest' });
  };

  Picker.prototype.onKey = function (e) {
    var isOpen = !this.list.hidden;
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      e.preventDefault();
      if (!isOpen) {
        this.open();
      }
      this.highlight(this.active + (e.key === 'ArrowDown' ? 1 : -1));
    } else if (e.key === 'Enter') {
      if (isOpen && this.active >= 0) {
        e.preventDefault();
        this.pick(this.matches[this.active]);
      }
    } else if (e.key === 'Escape') {
      if (isOpen) {
        e.preventDefault();
        this.close();
      }
    }
  };

  Picker.prototype.pick = function (it) {
    if (!it) {
      return;
    }
    this.city.value = it.name;
    this.setSite(it.id);
    if (this.postcode && it.postcode) {
      this.postcode.value = it.postcode;
      this.autoPostcode = it.postcode;
      this.postcode.dispatchEvent(new Event('change', { bubbles: true }));
    }
    this.message('');
    this.close();
    this.city.dispatchEvent(new Event('change', { bubbles: true }));
  };

  /**
   * Called after the list closes and once the county list has loaded: a typed name with exactly one
   * locality in the county is taken as picked; otherwise a soft hint (the address can still be saved).
   */
  Picker.prototype.settle = function (silent) {
    if (!this.items || !this.isRomania()) {
      return;
    }
    var value = this.city.value.trim();
    if (!value) {
      this.setSite('');
      return;
    }
    if (this.items.length === 1) {
      // Single-locality county: whatever the customer wrote (e.g. a sector) belongs to it.
      this.setSite(this.items[0].id);
      this.message('');
      return;
    }
    if (this.site && this.site.value) {
      for (var i = 0; i < this.items.length; i++) {
        if (this.items[i].id === this.site.value && this.items[i].key === norm(value)) {
          return;
        }
      }
    }
    var key = stripPrefix(norm(value));
    var same = this.items.filter(function (it) { return it.key === key; });
    if (same.length === 1) {
      this.setSite(same[0].id);
      if (!silent) {
        this.city.value = same[0].name;
        if (this.postcode && same[0].postcode && !this.postcode.value.trim()) {
          this.postcode.value = same[0].postcode;
          this.autoPostcode = same[0].postcode;
        }
      }
      this.message('');
      return;
    }
    this.setSite('');
    if (!silent) {
      this.message(same.length > 1 ? t.notPicked : t.noMatch, 'error');
    }
  };

  /** Submit guard: a Romanian address needs a locality picked from the list (or a unique exact name). */
  Picker.prototype.validate = function () {
    if (!this.isRomania() || !this.state.value || !this.items) {
      return true; // list not available: the server decides
    }
    this.close();
    this.settle(false);
    if (this.site && this.site.value) {
      return true;
    }
    this.message(t.notPicked, 'error');
    return false;
  };

  /* ---------------------------------------------------------------- */
  /*  Wiring                                                           */
  /* ---------------------------------------------------------------- */

  function initForm(form) {
    if (form.dataset.gawbFo) {
      return;
    }
    form.dataset.gawbFo = '1';

    if (cfg.phone) {
      initPhone(form);
    }
    if (cfg.picker && form.querySelector('input[name="city"]') && form.querySelector('select[name="id_state"]')) {
      form.gawbPicker = new Picker(form);
    }

    if (cfg.phone || form.gawbPicker) {
      // Capture phase: runs before the theme's/PrestaShop's own submit handlers.
      form.addEventListener('submit', function (e) {
        var bad = null;
        if (form.gawbPicker && !form.gawbPicker.validate()) {
          bad = form.gawbPicker.city;
        }
        Array.prototype.forEach.call(
          cfg.phone ? form.querySelectorAll('input[name="phone"], input[name="phone_mobile"]') : [],
          function (input) {
            if (!checkPhone(input) && !bad) {
              bad = input;
            }
          }
        );
        if (bad) {
          e.preventDefault();
          e.stopImmediatePropagation();
          bad.focus();
        }
      }, true);
    }
  }

  function initAll() {
    var forms = document.querySelectorAll('.js-address-form form');
    Array.prototype.forEach.call(forms, initForm);
  }

  onReady(function () {
    initAll();
    if (window.prestashop && typeof window.prestashop.on === 'function') {
      window.prestashop.on('updatedAddressForm', function () {
        setTimeout(initAll, 0);
      });
    }
  });
})();
