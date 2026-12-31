// UI helpers: theme, toasts, formatting
const UI = (() => {
  function getTheme() {
    return localStorage.getItem('cp_theme') || 'dark';
  }

  function applyTheme(theme) {
    const t = theme === 'light' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', t);
    localStorage.setItem('cp_theme', t);
    document.querySelectorAll('[data-theme-toggle]').forEach(btn => {
      btn.setAttribute('aria-label', t === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
      btn.innerHTML = t === 'dark'
        ? '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>'
        : '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>';
    });
  }

  function toggleTheme() {
    applyTheme(getTheme() === 'dark' ? 'light' : 'dark');
  }

  function initTheme() {
    applyTheme(getTheme());
    document.querySelectorAll('[data-theme-toggle]').forEach(btn => {
      btn.addEventListener('click', toggleTheme);
    });
  }

  function toast(message, type = 'info', timeout = 3200) {
    let wrap = document.querySelector('.toast-wrap');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.className = 'toast-wrap';
      document.body.appendChild(wrap);
    }
    // Keep the stack small so toasts never cover the screen (mobile)
    while (wrap.children.length >= 3) {
      wrap.removeChild(wrap.firstElementChild);
    }
    const el = document.createElement('div');
    el.className = `toast ${type}`;
    el.textContent = message;
    wrap.appendChild(el);
    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transition = 'opacity 180ms ease';
      setTimeout(() => el.remove(), 200);
    }, timeout);
  }

  function fmtMoney(value) {
    const n = Number(value || 0);
    return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function fmtDate(value) {
    if (!value) return '—';
    const d = new Date(value.replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short' });
  }

  function fmtDateShort(value) {
    if (!value) return '—';
    const d = new Date(value.replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return value;
    return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
  }

  function escapeHtml(str) {
    return String(str ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function statusBadge(status) {
    const map = {
      REQUESTED: ['badge-amber', 'Requested'],
      ACCEPTED: ['badge-cyan', 'Accepted'],
      ASSIGNED: ['badge-cyan', 'Assigned'],
      PICKED_UP: ['badge-cyan', 'Picked up'],
      IN_TRANSIT: ['badge-cyan', 'In transit'],
      OUT_FOR_DELIVERY: ['badge-amber', 'Out for delivery'],
      DELIVERED: ['badge-green', 'Delivered'],
      REJECTED: ['badge-red', 'Rejected'],
      CANCELLED: ['badge-gray', 'Cancelled'],
    };
    const [cls, label] = map[status] || ['badge-gray', status || 'Unknown'];
    return `<span class="badge ${cls}"><span class="status-dot"></span>${escapeHtml(label)}</span>`;
  }

  function initials(name) {
    return String(name || '?').trim().split(/\s+/).slice(0, 2).map(p => p[0]).join('').toUpperCase() || '?';
  }

  function setLoading(el, loading) {
    if (!el) return;
    el.disabled = !!loading;
    el.dataset.originalText = el.dataset.originalText || el.textContent;
    el.textContent = loading ? 'Please wait...' : el.dataset.originalText;
  }

  return { initTheme, toggleTheme, applyTheme, getTheme, toast, fmtMoney, fmtDate, fmtDateShort, escapeHtml, statusBadge, initials, setLoading };
})();

window.UI = UI;
