/* =====================================================
   Sports Court Reservation - Main JS
   ===================================================== */

document.addEventListener('DOMContentLoaded', function () {
  initSidebarToggle();
  initModals();
  initFlashToast();
  initConfirmButtons();
  initSearchFilter();
});

/* ---------- Sidebar toggle (mobile) ---------- */
function initSidebarToggle() {
  const toggleBtn = document.getElementById('menuToggle');
  const sidebar = document.getElementById('sidebar');
  if (!toggleBtn || !sidebar) return;

  toggleBtn.addEventListener('click', function () {
    sidebar.classList.toggle('show');
  });

  document.addEventListener('click', function (e) {
    if (window.innerWidth <= 992 && sidebar.classList.contains('show')) {
      if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
        sidebar.classList.remove('show');
      }
    }
  });
}

/* ---------- Modal handling ---------- */
function openModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) modal.classList.add('show');
}

function closeModal(modalId) {
  const modal = document.getElementById(modalId);
  if (modal) modal.classList.remove('show');
}

function initModals() {
  document.querySelectorAll('[data-open-modal]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      openModal(btn.getAttribute('data-open-modal'));
    });
  });

  document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      closeModal(btn.getAttribute('data-close-modal'));
    });
  });

  document.querySelectorAll('.modal-overlay').forEach(function (overlay) {
    overlay.addEventListener('click', function (e) {
      if (e.target === overlay) overlay.classList.remove('show');
    });
  });
}

/* Populate + open an edit modal from a row's data attributes */
function openEditModal(modalId, data) {
  Object.keys(data).forEach(function (key) {
    const field = document.querySelector('#' + modalId + ' [name="' + key + '"]');
    if (field) field.value = data[key];
  });
  openModal(modalId);
}

/* ---------- Toast notifications ---------- */
function showToast(type, message) {
  let container = document.querySelector('.toast-container');
  if (!container) {
    container = document.createElement('div');
    container.className = 'toast-container';
    document.body.appendChild(container);
  }

  const icons = { success: '✓', error: '✕', warning: '!' };
  const toast = document.createElement('div');
  toast.className = 'toast ' + type;
  toast.innerHTML = '<span>' + (icons[type] || '•') + '</span><span>' + message + '</span>';
  container.appendChild(toast);

  setTimeout(function () {
    toast.style.opacity = '0';
    toast.style.transition = 'opacity .3s';
    setTimeout(function () { toast.remove(); }, 300);
  }, 3500);
}

function initFlashToast() {
  const flashEl = document.getElementById('flash-data');
  if (!flashEl) return;
  const type = flashEl.getAttribute('data-type');
  const message = flashEl.getAttribute('data-message');
  if (type && message) showToast(type, message);
}

/* ---------- Confirmation dialog for delete/dangerous actions ---------- */
function initConfirmButtons() {
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      const message = el.getAttribute('data-confirm') || 'Apakah Anda yakin?';
      if (!confirm(message)) {
        e.preventDefault();
        e.stopPropagation();
      }
    });
  });
}

/* ---------- Client-side table search filter ---------- */
function initSearchFilter() {
  document.querySelectorAll('[data-table-search]').forEach(function (input) {
    const tableId = input.getAttribute('data-table-search');
    const table = document.getElementById(tableId);
    if (!table) return;

    input.addEventListener('keyup', function () {
      const query = input.value.toLowerCase();
      const rows = table.querySelectorAll('tbody tr');
      rows.forEach(function (row) {
        row.style.display = row.textContent.toLowerCase().includes(query) ? '' : 'none';
      });
    });
  });
}

/* ---------- Simple client-side form validation helper ---------- */
function validateForm(formId) {
  const form = document.getElementById(formId);
  if (!form) return true;
  let valid = true;

  form.querySelectorAll('[required]').forEach(function (field) {
    const errorEl = form.querySelector('.form-error[data-for="' + field.name + '"]');
    if (!field.value.trim()) {
      valid = false;
      field.style.borderColor = '#dc2626';
      if (errorEl) errorEl.textContent = 'Field ini wajib diisi.';
    } else {
      field.style.borderColor = '';
      if (errorEl) errorEl.textContent = '';
    }
  });

  return valid;
}

/* ---------- Auto-calculate booking price preview ---------- */
function calcBookingPreview(pricePerHourInputId, startInputId, endInputId, previewElId) {
  const priceInput = document.getElementById(pricePerHourInputId);
  const startInput = document.getElementById(startInputId);
  const endInput = document.getElementById(endInputId);
  const previewEl = document.getElementById(previewElId);
  if (!priceInput || !startInput || !endInput || !previewEl) return;

  function recalc() {
    const price = parseFloat(priceInput.value) || 0;
    const start = new Date(startInput.value);
    const end = new Date(endInput.value);
    if (!startInput.value || !endInput.value || end <= start) {
      previewEl.textContent = '-';
      return;
    }
    const hours = (end - start) / (1000 * 60 * 60);
    const total = hours * price;
    previewEl.textContent = 'Durasi: ' + hours.toFixed(2) + ' jam — Total: Rp ' +
      total.toLocaleString('id-ID');
  }

  [priceInput, startInput, endInput].forEach(function (el) {
    el.addEventListener('change', recalc);
    el.addEventListener('input', recalc);
  });
}
