/**
 * Shared dashboard sidebar: accordion menus + active route highlight.
 * Height comes from the inner list's scrollHeight so a collapsed flex
 * parent (max-height: 0) cannot report 0 and hide child items.
 */
(function () {
  'use strict';

  function normalizePath(pathname) {
    return (pathname || '/').replace(/\/+$/, '') || '/';
  }

  function menuForTrigger(trigger) {
    var id = trigger.getAttribute('aria-controls') || '';
    if (!id) {
      var href = trigger.getAttribute('href') || '';
      if (href.charAt(0) === '#') {
        id = href.slice(1);
      }
    }
    return id ? document.getElementById(id) : null;
  }

  function wrapBareMenus(sidebar) {
    sidebar.querySelectorAll('ul.sidebar-submenu-wrapper').forEach(function (ul) {
      var wrap = document.createElement('div');
      wrap.className = 'sidebar-submenu-wrapper';
      if (ul.classList.contains('expanded')) {
        wrap.classList.add('expanded');
      }
      wrap.id = ul.id;
      ul.removeAttribute('id');
      ul.classList.remove('sidebar-submenu-wrapper', 'expanded');
      if (!ul.classList.contains('sidebar-submenu')) {
        ul.classList.add('sidebar-submenu');
      }
      ul.parentNode.insertBefore(wrap, ul);
      wrap.appendChild(ul);
    });
  }

  function contentHeight(menu) {
    var inner = menu.querySelector('.sidebar-submenu') || menu;
    var height = inner.scrollHeight;
    if (height > 0) return height;
    var sum = 0;
    var children = inner.children;
    for (var i = 0; i < children.length; i++) {
      sum += children[i].offsetHeight;
    }
    return sum;
  }

  function setExpanded(trigger, menu, open) {
    if (!trigger || !menu) return;
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    menu.classList.toggle('expanded', open);
    if (open) {
      var height = contentHeight(menu);
      menu.style.maxHeight = (height > 0 ? height : 800) + 'px';
    } else {
      menu.style.maxHeight = '0px';
    }
  }

  function refreshOpenMenus(sidebar) {
    sidebar.querySelectorAll('.sidebar-submenu-wrapper.expanded').forEach(function (menu) {
      var height = contentHeight(menu);
      menu.style.maxHeight = (height > 0 ? height : 800) + 'px';
    });
  }

  function initAccordion(sidebar) {
    var triggers = Array.from(sidebar.querySelectorAll('.sidebar-nav-item.accordion-trigger'));

    triggers.forEach(function (trigger) {
      var menu = menuForTrigger(trigger);
      if (!menu) return;

      if (trigger.getAttribute('aria-expanded') === 'true' || menu.classList.contains('expanded')) {
        setExpanded(trigger, menu, true);
      } else {
        setExpanded(trigger, menu, false);
      }
    });

    sidebar.addEventListener('click', function (e) {
      var trigger = e.target.closest('.sidebar-nav-item.accordion-trigger');
      if (!trigger || !sidebar.contains(trigger)) return;
      e.preventDefault();
      e.stopPropagation();

      var menu = menuForTrigger(trigger);
      if (!menu) return;

      var isOpen = trigger.getAttribute('aria-expanded') === 'true';
      setExpanded(trigger, menu, !isOpen);
    });

    window.addEventListener('resize', function () {
      refreshOpenMenus(sidebar);
    });
    window.addEventListener('languageChanged', function () {
      refreshOpenMenus(sidebar);
    });
    window.addEventListener('load', function () {
      refreshOpenMenus(sidebar);
    });
    if (document.fonts && document.fonts.ready) {
      document.fonts.ready.then(function () {
        refreshOpenMenus(sidebar);
      });
    }
  }

  function markActiveLinks(sidebar) {
    var currentPath = normalizePath(window.location.pathname);
    var best = null;
    var bestLen = -1;

    sidebar.querySelectorAll('.sidebar-submenu-item[href], .sidebar-nav-item[href]').forEach(function (link) {
      if (link.classList.contains('accordion-trigger')) return;
      var href = link.getAttribute('href');
      if (!href || href === '#' || href.charAt(0) === '#') return;

      var linkPath;
      try {
        linkPath = normalizePath(new URL(href, window.location.origin).pathname);
      } catch (err) {
        return;
      }

      if (currentPath === linkPath || currentPath.indexOf(linkPath + '/') === 0) {
        if (linkPath.length > bestLen) {
          best = link;
          bestLen = linkPath.length;
        }
      }
    });

    if (!best) return;

    best.classList.add('active');
    best.setAttribute('aria-current', 'page');

    var parentMenu = best.closest('.sidebar-submenu-wrapper');
    if (!parentMenu) return;

    parentMenu.classList.add('expanded');
    var trigger = sidebar.querySelector('.sidebar-nav-item.accordion-trigger[aria-controls="' + parentMenu.id + '"]');
    if (trigger) trigger.classList.add('has-active');
    setExpanded(trigger, parentMenu, true);
  }

  /* ── Off-canvas drawer (below 992px) ─────────────────────────────────── */
  var drawerQuery = window.matchMedia('(max-width: 991.98px)');
  var lastFocus = null;

  function drawerEls() {
    return {
      sidebar: document.getElementById('dashboardSidebar'),
      overlay: document.getElementById('sidebarOverlay'),
      toggles: document.querySelectorAll('[data-sidebar-toggle]')
    };
  }

  function isDrawerOpen() {
    var s = document.getElementById('dashboardSidebar');
    return !!(s && s.classList.contains('mobile-open'));
  }

  function setDrawer(open) {
    var els = drawerEls();
    if (!els.sidebar) return;
    if (open && !drawerQuery.matches) return; // docked sidebar: nothing to open

    els.sidebar.classList.toggle('mobile-open', open);
    if (els.overlay) els.overlay.classList.toggle('active', open);
    document.body.classList.toggle('portal-drawer-open', open);
    els.toggles.forEach(function (btn) { btn.setAttribute('aria-expanded', open ? 'true' : 'false'); });

    if (open) {
      lastFocus = document.activeElement;
      els.sidebar.setAttribute('role', 'dialog');
      els.sidebar.setAttribute('aria-modal', 'true');
      var closeBtn = els.sidebar.querySelector('[data-sidebar-close]');
      // wait for visibility to flip before moving focus
      window.setTimeout(function () { if (closeBtn) closeBtn.focus({ preventScroll: true }); }, 30);
    } else {
      els.sidebar.removeAttribute('role');
      els.sidebar.removeAttribute('aria-modal');
      if (lastFocus && typeof lastFocus.focus === 'function' && document.contains(lastFocus)) {
        lastFocus.focus({ preventScroll: true });
      }
      lastFocus = null;
    }
  }

  // Kept global: older markup / page scripts call toggleSidebar() directly.
  window.toggleSidebar = function () { setDrawer(!isDrawerOpen()); };

  function trapFocus(e, sidebar) {
    var focusables = Array.prototype.filter.call(
      sidebar.querySelectorAll('a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])'),
      function (el) { return el.offsetParent !== null; }
    );
    if (!focusables.length) return;
    var first = focusables[0];
    var last = focusables[focusables.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  }

  function initMobileSidebar(sidebar) {
    var overlay = document.getElementById('sidebarOverlay');

    document.addEventListener('click', function (e) {
      if (e.target.closest('[data-sidebar-toggle]')) { e.preventDefault(); window.toggleSidebar(); return; }
      if (e.target.closest('[data-sidebar-close]')) { e.preventDefault(); setDrawer(false); return; }
    });
    if (overlay) overlay.addEventListener('click', function () { setDrawer(false); });

    // Navigating from the drawer closes it (so "back" returns to a clean page)
    sidebar.addEventListener('click', function (e) {
      var link = e.target.closest('a[href]');
      if (link && isDrawerOpen() && link.getAttribute('href').charAt(0) !== '#') setDrawer(false);
      if (e.target.closest('[data-open-saved-lectures]') && isDrawerOpen()) setDrawer(false);
    });

    document.addEventListener('keydown', function (e) {
      if (!isDrawerOpen()) return;
      if (e.key === 'Escape') { setDrawer(false); }
      else if (e.key === 'Tab') { trapFocus(e, sidebar); }
    });

    var onQueryChange = function (e) { if (!e.matches && isDrawerOpen()) setDrawer(false); };
    if (drawerQuery.addEventListener) drawerQuery.addEventListener('change', onQueryChange);
    else if (drawerQuery.addListener) drawerQuery.addListener(onQueryChange);
  }

  function initThemeButtons() {
    document.querySelectorAll('[data-theme-cycle]').forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        if (window.ThemeManager && typeof window.ThemeManager.cycleTheme === 'function') {
          window.ThemeManager.cycleTheme();
        }
      });
    });
  }

  function syncSidebarLogo() {
    var img = document.getElementById('portal-sidebar-logo');
    if (!img) return;
    var root = document.documentElement.classList;
    var file = root.contains('theme-dark') ? 'full_mark_dark.png'
             : root.contains('theme-light') ? 'logo_v2_blue.png'
             : 'logo_v2_gold.png';
    // swap only the file name so the app also works when served from a sub-path
    var next = img.getAttribute('src').replace(/[^\/?#]+(\?[^#]*)?$/, file);
    if (img.getAttribute('src') !== next) img.setAttribute('src', next);
  }

  document.addEventListener('DOMContentLoaded', function () {
    var sidebar = document.getElementById('dashboardSidebar');
    if (!sidebar) return;

    wrapBareMenus(sidebar);
    markActiveLinks(sidebar);
    initAccordion(sidebar);
    initMobileSidebar(sidebar);
    initThemeButtons();
    syncSidebarLogo();
    window.addEventListener('themechanged', syncSidebarLogo);
  });
})();
