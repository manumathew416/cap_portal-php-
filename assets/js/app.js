/**
 * Centralized Admission Portal (CAP) – MG University
 * Core UI Interactions, Sidebar Toggle, Form Validation & Live Index Preview
 */
document.addEventListener('DOMContentLoaded', () => {
  // Mobile Sidebar Toggle
  const sidebar = document.getElementById('capSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');
  const toggleBtn = document.getElementById('sidebarToggle');
  const closeBtn = document.getElementById('sidebarClose');

  const closeSidebar = () => {
    sidebar?.classList.remove('show');
    backdrop?.classList.remove('show');
  };

  toggleBtn?.addEventListener('click', () => {
    sidebar?.classList.toggle('show');
    backdrop?.classList.toggle('show');
  });
  closeBtn?.addEventListener('click', closeSidebar);
  backdrop?.addEventListener('click', closeSidebar);

  // Generic confirm dialog handler
  document.querySelectorAll('[data-confirm]').forEach((el) => {
    el.addEventListener('click', (e) => {
      const msg = el.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
      if (!window.confirm(msg)) {
        e.preventDefault();
      }
    });
  });

  // Loading indicator on form submit for forms marked data-loading
  document.querySelectorAll('form[data-loading]').forEach((form) => {
    form.addEventListener('submit', () => {
      if (!form.checkValidity()) return;
      const btn = form.querySelector('button[type="submit"]');
      if (btn && !btn.disabled) {
        btn.dataset.originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Processing...';
      }
    });
  });

  // Bootstrap client-side validation opt-in
  document.querySelectorAll('.needs-validation').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!form.checkValidity()) {
        event.preventDefault();
        event.stopPropagation();
      }
      form.classList.add('was-validated');
    });
  });

  // Auto-dismiss success/info alerts after 6s
  setTimeout(() => {
    document.querySelectorAll('.alert-success.alert-dismissible, .alert-info.alert-dismissible').forEach((alert) => {
      try {
        const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
        bsAlert.close();
      } catch (_) {}
    });
  }, 6000);

  // Live Index Mark Calculator on Academic Details form
  const academicForm = document.getElementById('academicMarksForm');
  if (academicForm) {
    const maxGrace = parseFloat(academicForm.dataset.maxGrace || '15');
    const getNum = (name) => {
      const el = academicForm.querySelector(`[name="${name}"]`);
      return el ? Math.max(0, parseFloat(el.value) || 0) : 0;
    };
    const updatePreview = () => {
      const coreObt = getNum('subject_1_mark') + getNum('subject_2_mark') + getNum('subject_3_mark') + getNum('subject_4_mark');
      const coreMax = Math.max(1, getNum('subject_1_max') + getNum('subject_2_max') + getNum('subject_3_max') + getNum('subject_4_max'));
      const langObt = getNum('language_1_mark') + getNum('language_2_mark');
      const langMax = Math.max(1, getNum('language_1_max') + getNum('language_2_max'));
      const totalObt = coreObt + langObt;
      const totalMax = coreMax + langMax;
      const corePct = (coreObt / coreMax) * 100;
      const grace = Math.min(getNum('grace_marks_claimed'), maxGrace);
      const indexMark = corePct + grace;

      const setText = (id, txt) => {
        const node = document.getElementById(id);
        if (node) node.textContent = txt;
      };
      setText('previewCoreObt', coreObt.toFixed(2));
      setText('previewCoreMax', coreMax.toFixed(2));
      setText('previewTotalObt', totalObt.toFixed(2));
      setText('previewTotalMax', totalMax.toFixed(2));
      setText('previewCorePct', corePct.toFixed(3) + '%');
      setText('previewGrace', grace.toFixed(2));
      setText('previewIndexMark', indexMark.toFixed(3));
    };
    academicForm.querySelectorAll('input[type="number"]').forEach((inp) => {
      inp.addEventListener('input', updatePreview);
    });
    updatePreview();
  }

  // Live 50% CAP seat split preview on Seat Matrix forms
  document.querySelectorAll('[data-total-seats-input]').forEach((input) => {
    const capPct = parseFloat(input.dataset.capPct || '50');
    const targetCap = document.querySelector(input.dataset.capTarget || '');
    const targetRem = document.querySelector(input.dataset.remTarget || '');
    const syncSplit = () => {
      const total = Math.max(0, parseInt(input.value || '0', 10));
      const cap = Math.floor((total * capPct) / 100);
      const rem = total - cap;
      if (targetCap) targetCap.textContent = cap;
      if (targetRem) targetRem.textContent = rem;
    };
    input.addEventListener('input', syncSplit);
    syncSplit();
  });

  // Table search filter (client-side quick filter)
  document.querySelectorAll('[data-table-filter]').forEach((input) => {
    const table = document.querySelector(input.dataset.tableFilter);
    if (!table) return;
    input.addEventListener('input', () => {
      const q = input.value.trim().toLowerCase();
      table.querySelectorAll('tbody tr').forEach((tr) => {
        const text = tr.textContent.toLowerCase();
        tr.style.display = text.includes(q) ? '' : 'none';
      });
    });
  });

  // Print helper buttons
  document.querySelectorAll('[data-print]').forEach((btn) => {
    btn.addEventListener('click', () => window.print());
  });
});

/**
 * Helper for CSRF-protected AJAX JSON calls.
 */
async function capFetch(url, options = {}) {
  const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const headers = Object.assign({
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-Token': token,
  }, options.headers || {});
  const resp = await fetch(url, Object.assign({}, options, { headers }));
  return resp.json();
}
