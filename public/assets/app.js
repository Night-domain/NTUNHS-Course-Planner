'use strict';
document.addEventListener('DOMContentLoaded', () => {
  const toggle = document.querySelector('[data-menu-toggle]');
  const sidebar = document.getElementById('app-sidebar');
  if (toggle && sidebar) {
    toggle.addEventListener('click', () => {
      const open = sidebar.classList.toggle('mobile-open');
      toggle.setAttribute('aria-expanded', String(open));
    });
    document.addEventListener('click', e => {
      if (window.innerWidth <= 900 && sidebar.classList.contains('mobile-open') && !sidebar.contains(e.target) && !toggle.contains(e.target)) {
        sidebar.classList.remove('mobile-open'); toggle.setAttribute('aria-expanded','false');
      }
    });
  }
  document.querySelectorAll('[data-dismiss]').forEach(button => button.addEventListener('click', () => button.closest('.notice')?.remove()));
  document.querySelectorAll('form[data-confirm]').forEach(form => form.addEventListener('submit', e => {
    if (!window.confirm(form.dataset.confirm)) e.preventDefault();
  }));
  document.querySelectorAll('[data-select-copy]').forEach(input => input.addEventListener('click', () => {
    input.select();
    try { navigator.clipboard?.writeText(input.value); } catch (_) { /* selection remains available */ }
  }));
  // Search uses GET and must navigate to a new URL containing the selected filters.
  // Using an explicit URL avoids stale results when the current page has extra query parameters.
  const searchForm = document.querySelector('form[data-course-search-form]');
  if (searchForm) {
    searchForm.addEventListener('submit', event => {
      if (!searchForm.checkValidity()) return;
      if (window.location.protocol === 'file:') {
        event.preventDefault();
        window.alert('這是 PHP 網站，請從 XAMPP 的 http://localhost/.../public/index.php 開啟，不要直接以檔案方式開啟。');
        return;
      }
      event.preventDefault();
      const target = new URL(searchForm.getAttribute('action') || 'index.php', window.location.href);
      target.search = new URLSearchParams(new FormData(searchForm)).toString();
      target.hash = '';
      const feedback = document.getElementById('search-feedback');
      if (feedback) feedback.textContent = '正在套用篩選條件…';
      const button = searchForm.querySelector('button[type="submit"]');
      if (button) button.classList.add('is-submitting');
      window.location.assign(target.toString());
    });
  }
  // Batch selection on the course search page; cards are associated with an external form.
  const bulkForm = document.querySelector('[data-bulk-add-form]');
  if (bulkForm) {
    const checkboxes = Array.from(document.querySelectorAll('input.course-select-checkbox[form="bulk-add-form"]'));
    const counter = bulkForm.querySelector('#bulk-add-count');
    const addButton = bulkForm.querySelector('[data-bulk-submit]');
    const selectAll = bulkForm.querySelector('[data-bulk-select-all]');
    const clear = bulkForm.querySelector('[data-bulk-clear]');
    const update = () => {
      const count = checkboxes.filter(el => el.checked).length;
      if (counter) counter.textContent = `已選 ${count} 門`;
      if (addButton) addButton.disabled = count === 0;
      checkboxes.forEach(el => el.closest('[data-course-card]')?.classList.toggle('is-picked', el.checked));
    };
    checkboxes.forEach(el => el.addEventListener('change', update));
    selectAll?.addEventListener('click', () => { checkboxes.forEach(el => { el.checked = true; }); update(); });
    clear?.addEventListener('click', () => { checkboxes.forEach(el => { el.checked = false; }); update(); });
    bulkForm.addEventListener('submit', event => {
      if (!checkboxes.some(el => el.checked)) {
        event.preventDefault();
        window.alert('請先勾選至少一門課程。');
      }
    });
    update();
  }
  // POST actions use submit-state styling, but GET searches must never be disabled.
  document.querySelectorAll('form').forEach(form => form.addEventListener('submit', () => {
    if (form.method.toLowerCase() === 'get') return;
    const button = form.querySelector('button[type="submit"]');
    if (button && form.checkValidity()) {
      button.classList.add('is-submitting');
      setTimeout(() => { button.disabled = true; }, 0);
    }
  }));
});
