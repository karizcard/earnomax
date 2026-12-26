(() => {
  const widget = document.querySelector('.elementor-element-39f9218b');
  if (!widget) return;
  const panels = new Map(Array.from(document.querySelectorAll('.em-panel'), panel => [panel.id.split('-').at(-1), panel]));
  const hover = matchMedia('(hover: hover) and (pointer: fine)');
  let active = null;
  let pointerPanel = null;
  let timeout = 0;
  const updateGlass = connectGlass();

  function connectGlass() {
    const mainNav = widget.querySelector('.elementor-nav-menu--main');
    const mainList = mainNav?.querySelector('ul.elementor-nav-menu');
    if (!mainList) return;
    const bubbles = document.createElement('span');
    bubbles.className = 'em-glass-bubbles';
    bubbles.setAttribute('aria-hidden', 'true');
    for (let index = 0; index < 9; index++) {
      const bubble = document.createElement('span');
      bubble.style.setProperty('--bubble-index', index);
      bubbles.append(bubble);
    }
    mainNav.prepend(bubbles);
    let pointedItem = null;
    let focusedItem = null;
    let glassItem = null;

    function topItem(target) {
      const item = target.closest('ul.elementor-nav-menu > li');
      return item?.parentElement === mainList ? item : null;
    }

    function positionGlass() {
      if (!glassItem) return;
      const bounds = glassItem.getBoundingClientRect();
      const navBounds = mainNav.getBoundingClientRect();
      mainNav.style.setProperty('--em-glass-x', `${bounds.left - navBounds.left}px`);
      mainNav.style.setProperty('--em-glass-y', `${bounds.top - navBounds.top + bounds.height / 2}px`);
      mainNav.style.setProperty('--em-glass-width', `${bounds.width}px`);
    }

    function update() {
      const item = pointedItem ?? focusedItem ?? (active ? topItem(active.button) : null);
      const panelItem = active && active.panel === pointerPanel ? topItem(active.button) : null;
      mainNav.classList.toggle('em-glass-bubbling', Boolean(item && (pointedItem || item === panelItem)));
      if (item === glassItem) return;
      mainNav.classList.toggle('em-glass-moving', Boolean(item && glassItem));
      glassItem = item;
      mainNav.classList.toggle('em-glass-visible', Boolean(item));
      positionGlass();
    }

    mainNav.classList.add('em-glass-nav');
    mainNav.addEventListener('pointerover', event => {
      if (event.pointerType !== 'mouse' || !hover.matches) return;
      // Keep the lens on the top-level item while crossing into its submenu.
      const next = topItem(event.target);
      if (next === pointedItem) return;
      pointedItem = next;
      update();
    });
    mainNav.addEventListener('pointerleave', () => {
      pointedItem = null;
      update();
    });
    mainNav.addEventListener('focusin', event => {
      focusedItem = event.target.matches(':focus-visible') ? topItem(event.target) : null;
      update();
    });
    mainNav.addEventListener('focusout', event => {
      if (mainNav.contains(event.relatedTarget)) return;
      focusedItem = null;
      update();
    });
    window.addEventListener('resize', positionGlass);
    return update;
  }

  // The custom panel owns the four enhanced submenus. Leave Elementor's other menus alone.
  if (window.jQuery) {
    window.jQuery(widget.querySelectorAll('ul.elementor-nav-menu')).on('beforeshow.smapi.earnixMega', (_event, submenu) => {
      if (submenu?.parentElement?.classList.contains('em-enhanced')) return false;
    });
  }

  function close(restore = false) {
    clearTimeout(timeout);
    if (!active) return;
    const { panel, button } = active;
    panel.hidden = true;
    button.setAttribute('aria-expanded', 'false');
    button.parentElement.classList.remove('em-panel-open');
    active = null;
    pointerPanel = null;
    if (restore && button.getClientRects().length) button.focus();
    updateGlass?.();
  }

  function position() {
    if (!active) return;
    if (!active.button.getClientRects().length) {
      close();
      return;
    }
    const bound = widget.getBoundingClientRect();
    const admin = document.getElementById('wpadminbar')?.getBoundingClientRect().bottom || 0;
    const ceiling = matchMedia('(max-width: 1024px)').matches ? Math.min(bound.bottom + 10, 105) : bound.bottom + 10;
    active.panel.style.setProperty('--em-top', Math.max(admin + 6, 12, ceiling) + 'px');
  }

  function open(panel, button, focusPanel = false) {
    clearTimeout(timeout);
    if (active?.panel !== panel || active?.button !== button) {
      close();
      preparePanel(panel);
      active = { panel, button };
      panel.hidden = false;
      button.setAttribute('aria-expanded', 'true');
      button.parentElement.classList.add('em-panel-open');
      position();
      updateGlass?.();
    }
    if (focusPanel) panel.querySelector('[aria-pressed="true"]')?.focus();
  }

  function scheduleClose(panel) {
    clearTimeout(timeout);
    timeout = setTimeout(() => {
      if (active?.panel !== panel || panel.matches(':hover')) return;
      pointerPanel = null;
      if (!panel.contains(document.activeElement)) close();
      else updateGlass?.();
    }, 240);
  }

  function connectInstitutionSpray(panel) {
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    let lastItem = null;
    let lastX = 0;
    let lastY = 0;
    let lastBurst = -Infinity;

    panel.addEventListener('pointermove', event => {
      if (event.pointerType !== 'mouse' || !hover.matches || reducedMotion.matches) return;
      const item = event.target.closest('.em-tab, .em-body .em-link');
      if (!item) {
        lastItem = null;
        return;
      }

      const { clientX, clientY, timeStamp } = event;
      if (timeStamp - lastBurst < 65) return;
      if (item === lastItem && Math.hypot(clientX - lastX, clientY - lastY) < 10) return;
      lastItem = item;
      lastX = clientX;
      lastY = clientY;
      lastBurst = timeStamp;

      const bounds = item.getBoundingClientRect();
      const spray = document.createElement('span');
      spray.className = 'em-pointer-spray';
      spray.setAttribute('aria-hidden', 'true');
      spray.style.setProperty('--em-spray-x', `${clientX - bounds.left - item.clientLeft}px`);
      spray.style.setProperty('--em-spray-y', `${clientY - bounds.top - item.clientTop}px`);
      item.append(spray);
      setTimeout(() => spray.remove(), 460);
    }, { passive: true });

    panel.addEventListener('pointerleave', () => { lastItem = null; });
  }

  function preparePanel(panel) {
    const content = panel.querySelector('.em-panel-content');
    if (!content) return;
    content.replaceWith(content.content);

    const institutions = panel.id === 'earnix-mega-157';
    if (institutions) connectInstitutionSpray(panel);
    const controls = panel.querySelectorAll('.em-tab');
    const bodies = panel.querySelectorAll('.em-body');
    function loadVisibleLogos() {
      if (!institutions) return;
      panel.querySelectorAll('.em-body:not([hidden]) img[loading="lazy"]').forEach(img => {
        img.loading = 'eager';
      });
    }
    function select(tab) {
      controls.forEach(control => control.setAttribute('aria-pressed', String(control === tab)));
      bodies.forEach(body => { body.hidden = body.id !== tab.getAttribute('aria-controls'); });
      loadVisibleLogos();
    }
    controls.forEach((tab, index) => {
      tab.addEventListener('click', () => select(tab));
      tab.addEventListener('pointerenter', e => {
        if (e.pointerType === 'mouse' && hover.matches && !document.activeElement?.classList.contains('em-tab')) select(tab);
      });
      tab.addEventListener('keydown', e => {
        const step = ['ArrowDown', 'ArrowLeft'].includes(e.key) ? 1 : ['ArrowUp', 'ArrowRight'].includes(e.key) ? -1 : 0;
        if (!step) return;
        e.preventDefault();
        const next = controls[(controls.length + index + step) % controls.length];
        select(next);
        next.focus();
      });
    });
    panel.querySelector('.em-close').addEventListener('click', () => close(true));
    panel.querySelectorAll('img').forEach(img => {
      img.addEventListener('error', () => { img.hidden = true; });
      if (institutions) {
        const ready = () => { img.classList.add('em-logo-ready'); };
        img.addEventListener('load', ready, { once: true });
        if (img.complete && img.naturalWidth) ready();
      } else if (img.complete && !img.naturalWidth) {
        img.hidden = true;
      }
    });
    loadVisibleLogos();
    panel.addEventListener('pointerenter', event => {
      if (active?.panel !== panel) return;
      clearTimeout(timeout);
      if (event.pointerType === 'mouse' && hover.matches) {
        pointerPanel = panel;
        updateGlass?.();
      }
    });
    panel.addEventListener('pointerleave', e => {
      if (e.pointerType === 'mouse' && hover.matches) scheduleClose(panel);
    });
  }

  panels.forEach((panel, id) => {
    widget.querySelectorAll('li.menu-item-' + id).forEach(item => {
      const link = item.querySelector(':scope > a');
      if (!link) return;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'em-trigger';
      button.setAttribute('aria-controls', panel.id);
      button.setAttribute('aria-expanded', 'false');
      button.setAttribute('aria-label', 'زیرمنوی ' + panel.querySelector('h2').textContent);
      const icon = document.createElement('i');
      icon.className = 'dashicons dashicons-arrow-down-alt2';
      icon.setAttribute('aria-hidden', 'true');
      button.append(icon);
      link.after(button);
      item.classList.add('em-enhanced');
      link.classList.remove('highlighted');

      let fromHover = false;
      item.addEventListener('pointerenter', e => {
        if (e.pointerType !== 'mouse' || !hover.matches || !item.closest('.elementor-nav-menu--main')) return;
        fromHover = active?.button !== button;
        open(panel, button);
        pointerPanel = panel;
        updateGlass?.();
      });
      item.addEventListener('pointerleave', () => {
        fromHover = false;
        if (active?.button === button) scheduleClose(panel);
      });
      button.addEventListener('click', () => {
        if (active?.button === button && !fromHover) close(true);
        else open(panel, button, true);
        fromHover = false;
      });
      // The original text link keeps its destination while its separate button opens the panel.
      link.addEventListener('click', e => e.stopPropagation());
    });
  });

  document.addEventListener('pointerdown', e => {
    if (active && !active.panel.contains(e.target) && !e.target.closest('.em-enhanced')) close();
  });
  document.addEventListener('focusin', e => {
    if (active && !active.panel.contains(e.target) && !widget.contains(e.target)) close();
  });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && active) {
      e.preventDefault();
      e.stopPropagation();
      close(true);
    }
  }, true);
  window.addEventListener('resize', position);
  window.addEventListener('scroll', position, { passive: true });
})();
