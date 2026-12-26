(() => {
  const digits = value => String(value).replace(/\d/g, digit => '۰۱۲۳۴۵۶۷۸۹'[digit]).replace('.', '٫');
  const searchKey = value => value.toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\s\u200c]+/g, '');
  const activate = (buttons, active) => buttons.forEach(button => {
    button.setAttribute('aria-pressed', String(button === active));
  });

  document.querySelectorAll('.pf-directory').forEach(directory => {
    const broker = directory.classList.contains('pf-brokers');
    const exchange = directory.classList.contains('pf-exchanges');
    const stock = directory.classList.contains('pf-stocks');
    const funds = directory.classList.contains('pf-funds');
    const gold = directory.classList.contains('pf-gold-platforms');
    directory.querySelectorAll('[data-pf-logo]').forEach(image => {
      const showName = () => {
        if (image.dataset.pfLogoFallback) {
          const fallback = image.dataset.pfLogoFallback;
          delete image.dataset.pfLogoFallback;
          image.src = fallback;
          return;
        }
        image.hidden = true;
        image.nextElementSibling.hidden = false;
      };
      image.addEventListener('error', showName);
      if (image.complete && !image.naturalWidth) showName();
    });
    const container = directory.querySelector('.pf-cards');
    const cards = Array.from(container.children);
    const search = directory.querySelector('.pf-name-search');
    const optionSearch = directory.querySelector('.pf-option-search');
    const filterOptions = () => {
      if (!optionSearch) return;
      const key = searchKey(optionSearch.value);
      directory.querySelectorAll('.pf-option-list label').forEach(label => {
        label.hidden = !searchKey(label.textContent).includes(key) && !label.querySelector('input').checked;
      });
    };
    const names = search ? new Map(cards.map(card => [
      card, searchKey([
        card.querySelector('.pf-name a').textContent,
        card.querySelector('.pf-en')?.textContent || '',
        card.dataset.fundManager || '',
      ].join(' ')),
    ])) : null;
    const count = directory.querySelector('.pf-count');
    const empty = directory.querySelector('.pf-empty');
    const ratingButtons = directory.querySelectorAll('[data-pf-rating]');
    const checkboxes = Array.from(directory.querySelectorAll('[data-pf-service], [data-pf-tool], [data-pf-platform], [data-pf-group]'));
    const resetButton = directory.querySelector('.pf-reset');
    const ranges = Array.from(directory.querySelectorAll('[data-pf-range]'), group => ({
      key: group.dataset.pfRange,
      group,
      low: group.querySelector('[data-pf-edge="low"]'),
      high: group.querySelector('[data-pf-edge="high"]'),
    }));
    const sortButtons = directory.querySelectorAll('[data-pf-sort]');
    const viewButtons = directory.querySelectorAll('[data-pf-view]');
    const filterToggle = directory.querySelector('.pf-filter-toggle');
    const comparison = directory.querySelector('.pf-comparison');
    const pagination = directory.querySelector('.pf-pagination');
    const pageSize = 12;
    const selected = new Set();
    let rating = 'all';
    let page = 1;

    function filter(reset = false) {
      if (reset) page = 1;
      const services = Array.from(directory.querySelectorAll('[data-pf-service]:checked'), input => input.dataset.pfService);
      const tools = Array.from(directory.querySelectorAll('[data-pf-tool]:checked'), input => input.dataset.pfTool);
      const platforms = Array.from(directory.querySelectorAll('[data-pf-platform]:checked'), input => input.dataset.pfPlatform);
      const groups = new Map();
      directory.querySelectorAll('[data-pf-group]:checked').forEach(input => {
        const key = input.dataset.pfGroup;
        if (!groups.has(key)) groups.set(key, []);
        groups.get(key).push(input.value);
      });
      const selectedGroups = Array.from(groups);
      const activeRanges = ranges.filter(({ low, high }) => low.value !== low.min || high.value !== high.max);
      const needle = search ? searchKey(search.value) : '';
      const matches = Array.from(container.children).filter(card => {
        const data = card.dataset;
        return (!needle || names.get(card).includes(needle))
          && (rating === 'all' || (data.rating !== '' && Number(data.rating) >= Number(rating)))
          && services.every(service => data[service] === '1')
          && (!tools.length || tools.some(tool => data.pfTools.split('|').includes(tool)))
          && (!platforms.length || platforms.some(platform => data.pfPlatforms.split('|').includes(platform)))
          && selectedGroups.every(([key, values]) => {
            const options = (card.getAttribute('data-pf-' + key) || '').split('|');
            return values.some(value => options.includes(value));
          })
          && activeRanges.every(({ key, low, high }) => {
            const value = card.getAttribute('data-pf-' + key);
            return value !== '' && Number(value) >= Number(low.value) && Number(value) <= Number(high.value);
          });
      });
      const total = Math.ceil(matches.length / pageSize);
      page = Math.min(page, total || 1);
      const visible = new Set(matches.slice((page - 1) * pageSize, page * pageSize));
      cards.forEach(card => { card.hidden = !visible.has(card); });
      count.textContent = digits(matches.length) + ' نتیجه';
      empty.hidden = matches.length !== 0;
      pagination.replaceChildren();
      pagination.hidden = total < 2;
      if (total < 2) return;

      function addButton(label, target, disabled = false, current = false) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.disabled = disabled;
        if (current) button.setAttribute('aria-current', 'page');
        button.addEventListener('click', () => {
          page = target;
          filter();
          pagination.querySelector('[aria-current="page"]').focus({ preventScroll: true });
          count.scrollIntoView({ block: 'center' });
        });
        pagination.append(button);
      }
      addButton('قبلی', page - 1, page === 1);
      for (let number = 1; number <= total; number++) {
        if (number === 1 || number === total || Math.abs(number - page) <= 2) {
          addButton(digits(number), number, false, number === page);
        } else if (Math.abs(number - page) === 3) {
          const gap = document.createElement('span');
          gap.textContent = '…';
          pagination.append(gap);
        }
      }
      addButton('بعدی', page + 1, page === total);
    }

    function updateRange({ group, low, high }, changed) {
      if (Number(low.value) > Number(high.value)) changed.value = changed === low ? high.value : low.value;
      group.querySelector('[data-pf-low-value]').textContent = digits(low.value);
      group.querySelector('[data-pf-high-value]').textContent = digits(high.value);
      const width = Number(high.max) - Number(low.min);
      if (!width) return;
      const percent = value => ((Number(value) - Number(low.min)) / width) * 100 + '%';
      group.style.setProperty('--pf-range-start', percent(low.value));
      group.style.setProperty('--pf-range-end', percent(high.value));
    }

    function compare() {
      comparison.replaceChildren();
      comparison.hidden = selected.size === 0;
      if (!selected.size) return;
      const table = document.createElement('table');
      const caption = table.createCaption();
      caption.textContent = gold ? 'مقایسه پلتفرم‌های طلا' : (funds ? 'مقایسه صندوق‌ها' : (stock ? 'مقایسه کارگزاری‌ها' : (exchange ? 'مقایسه صرافی‌ها' : (broker ? 'مقایسه بروکرها' : 'مقایسه پراپ‌ها'))));
      const header = table.createTHead().insertRow();
      const body = table.createTBody();
      const columns = gold ? ['پلتفرم', 'امتیاز', 'حداقل خرید', 'کارمزد معاملات', 'شعب فیزیکی', 'نوع طلا', 'وضعیت در منبع']
        : funds ? ['نام صندوق', 'امتیاز', 'نوع صندوق', 'آغاز فعالیت', 'مدیر صندوق', 'شیوه معامله']
        : stock ? ['نام کارگزاری', 'امتیاز', 'تأسیس', 'شعب فیزیکی', 'سامانه اختصاصی'] : [
        exchange ? 'نام صرافی' : (broker ? 'نام بروکر' : 'نام پراپ'),
        'امتیاز', 'سال تأسیس', exchange ? 'کارمزد میکر' : (broker ? 'حداقل واریز' : 'خدمات به ایران'),
      ];
      columns.forEach(label => {
        const heading = document.createElement('th');
        heading.scope = 'col';
        heading.textContent = label;
        header.append(heading);
      });
      selected.forEach(card => {
        const row = body.insertRow();
        const { rating, yearLabel, iran } = card.dataset;
        const deposit = card.getAttribute('data-pf-min_deposit');
        const fee = card.getAttribute('data-pf-exchange_maker_fee');
        const branches = card.getAttribute('data-pf-stock_branches');
        const values = [card.querySelector('.pf-name a').textContent, rating ? digits(rating) : '—'];
        if (gold) {
          const { goldMinimum, goldFee, goldBranches, goldProducts, goldStatus } = card.dataset;
          values.push(...[goldMinimum, goldFee, goldBranches, goldProducts, goldStatus].map(value => digits(value || '—')));
        } else if (funds) {
          const { pfFundType, fundDateLabel, fundManager, pfFundTrade } = card.dataset;
          values.push(pfFundType || '—', fundDateLabel || '—', fundManager || '—', pfFundTrade || '—');
        } else if (stock) {
          values.push(card.dataset.pfStockDateLabel || yearLabel || '—', branches ? digits(branches) : '—', card.dataset.pfStockPlatform || '—');
        } else {
          values.push(yearLabel || '—', exchange ? (fee ? digits(fee) + '٪' : '—') : (broker ? (deposit ? digits(deposit) + ' دلار' : '—') : (iran === '1' ? 'دارد' : '—')));
        }
        values.forEach(value => { row.insertCell().textContent = value; });
      });
      comparison.append(table);
      if (funds || gold) {
        const clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'pf-compare pf-compare-clear';
        clear.textContent = 'پاک کردن مقایسه';
        clear.addEventListener('click', () => {
          selected.clear();
          cards.forEach(card => card.querySelector('.pf-compare').setAttribute('aria-pressed', 'false'));
          compare();
          search?.focus();
        });
        comparison.append(clear);
      }
    }

    ratingButtons.forEach(button => button.addEventListener('click', () => {
      activate(ratingButtons, button);
      rating = button.dataset.pfRating;
      filter(true);
    }));
    sortButtons.forEach(button => button.addEventListener('click', () => {
      activate(sortButtons, button);
      const sort = button.dataset.pfSort;
      const descending = (a, b, key) => Number(b.dataset[key] || -1) - Number(a.dataset[key] || -1);
      const ascending = (a, b, key) => (Number(a.dataset[key] || Infinity) - Number(b.dataset[key] || Infinity)) || 0;
      [...cards].sort((a, b) => {
        const primary = sort === 'popular' ? descending(a, b, 'popular') || descending(a, b, 'rating')
          : sort === 'reviews' ? descending(a, b, 'reviews')
          : sort === 'fee' ? ascending(a, b, 'goldFeeValue')
          : sort === 'minimum' ? ascending(a, b, 'goldMinimumValue') : 0;
        return primary || Number(a.dataset.order) - Number(b.dataset.order);
      }).forEach(card => container.append(card));
      filter(true);
    }));
    viewButtons.forEach(button => button.addEventListener('click', () => {
      activate(viewButtons, button);
      container.classList.toggle('pf-grid', button.dataset.pfView === 'grid');
    }));
    checkboxes.forEach(input => input.addEventListener('change', () => filter(true)));
    search?.addEventListener('input', () => filter(true));
    optionSearch?.addEventListener('input', filterOptions);
    ranges.forEach(range => [range.low, range.high].forEach(input => {
      input.addEventListener('input', () => {
        updateRange(range, input);
        filter(true);
      });
    }));
    resetButton.hidden = false;
    resetButton.addEventListener('click', () => {
      rating = 'all';
      if (search) search.value = '';
      if (optionSearch) optionSearch.value = '';
      activate(ratingButtons, ratingButtons[0]);
      checkboxes.forEach(input => { input.checked = false; });
      filterOptions();
      ranges.forEach(range => {
        range.low.value = range.low.min;
        range.high.value = range.high.max;
        updateRange(range, range.low);
      });
      filter(true);
    });
    filterToggle.addEventListener('click', () => {
      filterToggle.setAttribute('aria-expanded', String(filterToggle.getAttribute('aria-expanded') !== 'true'));
    });
    cards.forEach(card => {
      const button = card.querySelector('.pf-compare');
      button.addEventListener('click', () => {
        if (selected.has(card)) selected.delete(card);
        else selected.add(card);
        button.setAttribute('aria-pressed', String(selected.has(card)));
        compare();
      });
    });
    directory.querySelectorAll('[data-pf-quick-pair]').forEach(button => {
      button.addEventListener('click', () => {
        const pair = button.dataset.pfQuickPair.split('|');
        selected.clear();
        cards.forEach(card => {
          const active = pair.includes(card.dataset.order);
          if (active) selected.add(card);
          card.querySelector('.pf-compare').setAttribute('aria-pressed', String(active));
        });
        compare();
        comparison.focus();
      });
    });
    directory.classList.add('pf-enhanced');
    filter();
  });
})();
