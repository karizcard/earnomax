(() => {
  const profile = document.querySelector('.earnix-profile');
  if (!profile) return;

  const persianNumber = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 4 });
  const experiences = profile.querySelector('#ep-comments');
  if (experiences && window.fetch) {
    const status = experiences.querySelector('[data-ep-experience-status]');
    let busy = false;
    const getList = () => experiences.querySelector('[data-ep-experience-list]');
    const showStatus = (message = '') => {
      status.textContent = message;
      status.hidden = !message;
    };
    const request = async (url, options) => {
      const response = await fetch(url, {
        ...options,
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { 'Accept': 'application/json', 'X-Earnix-Experience': '1' },
      });
      const data = await response.json();
      if (!response.ok) return { error: data.message || 'انجام این کار ممکن نشد.' };
      return data;
    };
    const replaceList = (html) => {
      const fragment = document.createElement('template');
      fragment.innerHTML = html;
      const list = fragment.content.querySelector('[data-ep-experience-list]');
      if (!list) throw new Error('Missing experience list');
      getList().replaceWith(list);
    };
    const openReply = (link, draft = '') => {
      const reply = getList().querySelector('[data-ep-reply-template]').content.cloneNode(true);
      reply.querySelector('[name="experience_comment"]').value = link.closest('.ep-experience-entry').id.slice('comment-'.length);
      reply.querySelector('[data-ep-reply-name] bdi').textContent = link.dataset.epReply;
      const input = reply.querySelector('textarea');
      input.value = draft;
      link.closest('.ep-experience-controls').after(reply);
      return input;
    };

    experiences.addEventListener('click', async (event) => {
      if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
      const link = event.target.closest('a');
      if (!link) return;
      const template = getList().querySelector('[data-ep-reply-template]');
      if (link.hasAttribute('data-ep-reply') && template) {
        event.preventDefault();
        if (busy) return;
        const current = experiences.querySelector('#ep-reply-form');
        const entry = link.closest('.ep-experience-entry');
        const id = entry.id.slice('comment-'.length);
        if (current?.querySelector('[name="experience_comment"]').value === id) {
          current.querySelector('textarea').focus();
          return;
        }
        current?.remove();
        openReply(link).focus();
        return;
      }
      if (link.hasAttribute('data-ep-cancel-reply')) {
        event.preventDefault();
        if (busy) return;
        const entry = link.closest('.ep-experience-entry');
        link.closest('#ep-reply-form').remove();
        entry.querySelector('[data-ep-reply]')?.focus();
        return;
      }
      if (!link.closest('[data-ep-list-nav]')) return;
      event.preventDefault();
      if (busy || link.hasAttribute('aria-current')) return;
      busy = true;
      const isSort = link.hasAttribute('data-ep-sort');
      const page = new URL(link.href);
      const url = new URL(page);
      url.searchParams.set('experience_fragment', '1');
      try {
        const data = await request(url);
        if (data.error) {
          showStatus(data.error);
          return;
        }
        replaceList(data.html);
        history.replaceState(history.state, '', page);
        showStatus();
        if (isSort) {
          getList().querySelector('[data-ep-sort][aria-current]')?.focus({ preventScroll: true });
        } else {
          experiences.scrollIntoView({ block: 'start' });
        }
      } catch {
        showStatus('دریافت دیدگاه‌ها ممکن نشد. دوباره تلاش کنید.');
      } finally {
        busy = false;
      }
    });

    experiences.addEventListener('submit', async (event) => {
      const form = event.target;
      if (!form.elements.namedItem('_earnix_experience_nonce')) return;
      event.preventDefault();
      if (busy) return;
      busy = true;
      const button = event.submitter;
      const body = new FormData(form);
      if (button?.name) body.set(button.name, button.value);
      body.set('experience_page', getList().dataset.page);
      body.set('experience_sort', getList().dataset.sort);
      if (button) button.disabled = true;
      form.setAttribute('aria-busy', 'true');
      form.querySelector('[data-ep-experience-error]')?.remove();
      const showError = (message) => {
        const error = document.createElement('p');
        error.className = 'ep-experience-notice';
        error.setAttribute('data-ep-experience-error', '');
        error.setAttribute('role', 'alert');
        form.append(error);
        error.textContent = message;
      };
      showStatus();
      try {
        const data = await request(form.action, { method: 'POST', body });
        if (data.error) {
          showError(data.error);
          return;
        }
        if (button?.matches('.ep-experience-like')) {
          if (data.html) {
            const id = button.closest('.ep-experience-entry').id;
            const restoreFocus = document.activeElement === button || document.activeElement === document.body;
            const reply = experiences.querySelector('#ep-reply-form');
            const replyId = reply?.querySelector('[name="experience_comment"]').value;
            const draft = reply?.querySelector('textarea').value;
            replaceList(data.html);
            const replyLink = replyId && document.getElementById(`comment-${replyId}`)?.querySelector('[data-ep-reply]');
            if (replyLink) openReply(replyLink, draft);
            if (restoreFocus) {
              const next = document.getElementById(id)?.querySelector('.ep-experience-like')
                ?? getList().querySelector('[data-ep-sort][aria-current]');
              next?.focus({ preventScroll: true });
            }
            return;
          }
          const count = persianNumber.format(data.count);
          button.setAttribute('aria-pressed', String(data.liked));
          button.setAttribute('aria-label', `پسندیدن، ${count} پسند`);
          button.value = data.liked ? 'unlike' : 'like';
          button.querySelector('[data-ep-like-count]').textContent = count;
        } else {
          replaceList(data.html);
          form.reset();
          showStatus(data.message);
        }
      } catch {
        showError('ارتباط برای انجام این کار برقرار نشد. دوباره تلاش کنید.');
      } finally {
        if (button) button.disabled = false;
        form.removeAttribute('aria-busy');
        busy = false;
      }
    });
  }

  const normalize = (value) => value.toLowerCase().replace(/[يى]/g, 'ی').replace(/ك/g, 'ک')
    .replace(/[\u200c\u200e\u200f]/g, '').replace(/[۰-۹]/g, (digit) => digit.charCodeAt(0) - 0x06f0)
    .replace(/[٠-٩]/g, (digit) => digit.charCodeAt(0) - 0x0660).replace(/\s+/g, ' ').trim();
  const readNumber = (value) => {
    const input = normalize(value).replace(/\s/g, '').replace(/٫/g, '.');
    return /^(?:(?:\d+|\d{1,3}(?:[٬,]\d{3})+)(?:\.\d+)?|\.\d+)$/.test(input)
      ? Number(input.replace(/[٬,]/g, '')) : NaN;
  };

  const share = profile.querySelector('[data-ep-share]');
  if (share && navigator.clipboard?.writeText) {
    share.hidden = false;
    share.addEventListener('click', async () => {
      const url = document.querySelector('link[rel="canonical"]')?.href || location.href.split('#')[0];
      try {
        await navigator.clipboard.writeText(url);
        share.lastChild.textContent = ' پیوند کپی شد';
      } catch {
        share.lastChild.textContent = ' کپی انجام نشد';
      }
    });
  }

  const navigation = Array.from(profile.querySelectorAll('.ep-section-nav a'));
  const markCurrent = () => {
    for (const link of navigation) {
      if (link.hash === location.hash) link.setAttribute('aria-current', 'location');
      else link.removeAttribute('aria-current');
    }
  };
  addEventListener('hashchange', markCurrent);
  markCurrent();

  const more = profile.querySelector('.ep-nav-more');
  if (more) {
    more.addEventListener('click', (event) => {
      const link = event.target.closest('a');
      if (!link) return;
      more.open = false;
      const section = document.getElementById(link.hash.slice(1));
      if (section) {
        section.tabIndex = -1;
        section.focus({ preventScroll: true });
      }
    });
    more.addEventListener('keydown', (event) => {
      if (event.key !== 'Escape' || !more.open) return;
      more.open = false;
      more.querySelector('summary').focus();
    });
  }

  const explorer = profile.querySelector('[data-ep-facts]');
  if (explorer) {
    const search = explorer.querySelector('.ep-fact-search');
    const input = search.querySelector('input');
    const status = search.querySelector('[data-ep-search-status]');
    let filtering = false;
    const groups = Array.from(explorer.querySelectorAll('[data-ep-fact-group]'), (group) => ({
      element: group,
      open: group.open,
      title: normalize(group.querySelector('summary bdi').textContent),
      rows: Array.from(group.querySelectorAll('[data-ep-fact]'), (row) => ({
        element: row, value: normalize(row.textContent),
      })),
    }));
    input.addEventListener('input', () => {
      const query = normalize(input.value);
      let count = 0;
      for (const group of groups) {
        if (!filtering) group.open = group.element.open;
        let matches = 0;
        for (const row of group.rows) {
          const visible = !query || group.title.includes(query) || row.value.includes(query);
          row.element.hidden = !visible;
          if (visible) matches++;
        }
        group.element.hidden = matches === 0;
        group.element.open = query ? matches > 0 : group.open;
        count += matches;
      }
      filtering = Boolean(query);
      status.textContent = query ? (count ? persianNumber.format(count) + ' مشخصه پیدا شد' : 'مشخصه‌ای پیدا نشد') : '';
    });
    search.hidden = false;
  }

  const comparison = profile.querySelector('[data-ep-compare]');
  if (comparison) {
    const accounts = Object.entries(JSON.parse(comparison.dataset.epCompare));
    const names = comparison.querySelectorAll('[data-ep-name]');
    const selects = Array.from(comparison.querySelectorAll('[data-ep-account]'));
    const table = comparison.querySelector('tbody');
    const update = () => {
      const selected = selects.map((select) => accounts[Number(select.value)]);
      const fields = new Set(selected.flatMap(([, stats]) => Object.keys(stats)));
      selected.forEach(([name], index) => { names[index].textContent = name; });
      table.replaceChildren();
      for (const key of fields) {
        const row = table.insertRow();
        const heading = document.createElement('th');
        heading.scope = 'row';
        heading.textContent = key;
        row.append(heading);
        for (const [, stats] of selected) {
          const cell = row.insertCell();
          cell.textContent = Object.hasOwn(stats, key) ? stats[key] : 'ثبت نشده';
        }
      }
    };
    selects.forEach((select, index) => {
      accounts.forEach(([name], item) => select.add(new Option(name, item)));
      select.value = String(index);
      select.addEventListener('change', update);
    });
    update();
    comparison.hidden = false;
    profile.querySelector('a[href="#ep-account-compare"]').hidden = false;
  }

  const form = profile.querySelector('[data-ep-calculator]');
  if (!form) return;
  const results = form.querySelector('.ep-calc-results');
  const status = form.querySelector('[data-ep-calculator-status]');
  const output = results.querySelectorAll('output');
  const mode = form.dataset.epCalculator;
  const estimates = {
    broker: ({ lots, spread, pip, commission }) => {
      if (lots <= 0 || pip <= 0) return [];
      const spreadCost = lots * spread * pip;
      const commissionCost = lots * commission * 2;
      return [spreadCost, commissionCost, spreadCost + commissionCost];
    },
    exchange: ({ amount, rate }) => amount > 0 && rate <= 100 ? [amount * rate / 100] : [],
    bourse: ({ amount, rate }) => {
      if (amount <= 0 || rate > 100) return [];
      const fee = amount * rate / 100;
      return [fee, amount + fee];
    },
    prop: ({ amount, daily, overall }) => amount > 0 && daily <= 100 && overall <= 100
      ? [amount * daily / 100, amount * overall / 100] : [],
    funds: ({ price, nav }) => price > 0 && nav > 0 ? [(price / nav - 1) * 100] : [],
    gold_platform: ({ weight, price, rate }) => {
      if (weight <= 0 || price <= 0 || rate > 100) return [];
      const amount = weight * price;
      const fee = amount * rate / 100;
      return [amount, fee, amount + fee];
    },
  };
  form.addEventListener('submit', (event) => {
    event.preventDefault();
    const values = Object.fromEntries(Array.from(new FormData(form), ([label, value]) => [label, readNumber(value)]));
    const result = Object.values(values).every(Number.isFinite) ? estimates[mode](values) : [];
    if (result.length !== output.length || !result.every(Number.isFinite)) {
      results.hidden = true;
      status.textContent = 'مقدار ورودی‌ها را بررسی کنید. نرخ کارمزد یا افت باید بین صفر و ۱۰۰ باشد.';
      return;
    }
    status.textContent = '';
    result.forEach((value, index) => { output[index].textContent = persianNumber.format(value); });
    results.hidden = false;
  });
  const clearEstimate = () => {
    results.hidden = true;
    status.textContent = '';
  };
  form.addEventListener('input', clearEstimate);
  const preset = form.querySelector('[data-ep-preset]');
  preset?.addEventListener('click', () => {
    const exactNumber = new Intl.NumberFormat('fa-IR', { useGrouping: false, maximumFractionDigits: 20 });
    for (const [field, value] of Object.entries(JSON.parse(preset.dataset.epPreset))) {
      form.elements.namedItem(field).value = exactNumber.format(Number(value));
    }
    clearEstimate();
  });
  form.hidden = false;
})();
