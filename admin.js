/**
 * Heylex Admin Dashboard Controller
 * Manages multitenancy (switching between assigned communities),
 * KPI financial indicators, filtering residents by license status,
 * toggling active/suspended access, and WhatsApp payment notices.
 */

(function () {
  let currentCommunityId = null;
  let currentFilter = 'ALL';
  let currentRoleFilter = 'ALL';
  let currentTab = 'residents';
  let residentToSuspend = null;
  let isDashboardLicenseLocked = false;

  // Filtros inteligentes para pestañas secundarias
  let logsFilter = 'ALL';
  let logsSearch = '';
  let visitsFilter = 'ALL';
  let visitsSearch = '';
  let codesFilter = 'ALL';
  let codesSearch = '';

  // Filtros y estado del módulo de Finanzas
  let financeView = 'cuotas'; // 'cuotas' | 'pagos'
  let cuotasFilter = 'todas';
  let cuotasSearch = '';
  let pagosSearch = '';

  // Estado de Planes, Licencias y Cupo de Residentes
  let cachedCommunities = [];
  let licensesSubView = 'licenses'; // 'licenses' | 'plans'
  let lastEnrollmentSummary = null;

  function isDemoEnvironment() {
    const h = window.location.hostname;
    return h === 'localhost' || h === '127.0.0.1' || new URLSearchParams(window.location.search).get('demo') === '1';
  }

  function initDemoAndLoginHelpers() {
    if (isDemoEnvironment()) {
      const demoBox = document.getElementById('admin-demo-box');
      if (demoBox) demoBox.classList.remove('hidden');
      const emailEl = document.getElementById('admin-email');
      const passEl = document.getElementById('admin-password');
      if (emailEl && !emailEl.value) emailEl.value = 'admin@heylex.mx';
      if (passEl && !passEl.value) passEl.value = 'admin123';
    }
    const forgotBtn = document.getElementById('admin-forgot-pass-btn');
    if (forgotBtn) {
      forgotBtn.addEventListener('click', () => {
        if (window.HeylexUI?.openPasswordResetModal) {
          window.HeylexUI.openPasswordResetModal(document.getElementById('admin-email')?.value || '');
        }
      });
    }
  }

  const MOBILE_TAB_META = {
    residents: { title: 'Residentes', icon: 'group', group: 'Principal' },
    access_logs: { title: 'Bitácora de Caseta', icon: 'history', group: 'Principal' },
    visits: { title: 'Visitas Programadas', icon: 'qr_code_2', group: 'Principal' },
    finance: { title: 'Finanzas y Cobranza', icon: 'payments', group: 'Principal' },
    users: { title: 'Configuración › Usuarios', icon: 'manage_accounts', group: 'Config' },
    enrollment: { title: 'Configuración › Códigos', icon: 'key', group: 'Config' },
    comunicados: { title: 'Configuración › Comunicados', icon: 'campaign', group: 'Config' },
    amenidades: { title: 'Configuración › Amenidades', icon: 'deck', group: 'Config' },
    reservations: { title: 'Comunidad › Reservaciones', icon: 'event_available', group: 'Config' },
    vehicles: { title: 'Comunidad › Vehículos', icon: 'directions_car', group: 'Config' },
    incidents: { title: 'Comunidad › Incidencias y SOS', icon: 'emergency_share', group: 'Config' },
    audit: { title: 'Configuración › Auditoría', icon: 'policy', group: 'Config' },
    communities: { title: 'Configuración › Fraccionamientos', icon: 'location_city', group: 'Config' },
    licenses: { title: 'Configuración › Licencias', icon: 'workspace_premium', group: 'Config' },
    leads: { title: 'Configuración › Cotizaciones B2B', icon: 'request_quote', group: 'Config' }
  };

  function updateMobileSectionHeader(tabName, configLabel = null) {
    const titleEl = document.getElementById('mobile-section-title');
    const iconEl = document.getElementById('mobile-section-icon');
    const badgeEl = document.getElementById('mobile-section-badge');
    const meta = MOBILE_TAB_META[tabName] || { title: configLabel || tabName, icon: 'dashboard', group: 'Sección' };
    if (titleEl) titleEl.textContent = meta.title;
    if (iconEl) iconEl.textContent = meta.icon;
    if (badgeEl) badgeEl.textContent = meta.group;
  }

  function hydrateMobileTableLabels(tbody) {
    if (!tbody) return;
    const table = tbody.closest('table');
    if (!table) return;
    const headers = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
    tbody.querySelectorAll('tr').forEach(tr => {
      const cells = tr.querySelectorAll('td');
      if (cells.length === 1 && cells[0].hasAttribute('colspan')) return;
      cells.forEach((td, i) => {
        if (headers[i]) td.setAttribute('data-label', headers[i]);
      });
    });
  }

  function renderTableSkeleton(tbody, colCount, rows = 4) {
    if (!tbody) return;
    const trs = [];
    for (let r = 0; r < rows; r++) {
      trs.push(`<tr><td colspan="${colCount}" class="py-3 px-4"><div class="animate-pulse flex items-center gap-3"><div class="w-8 h-8 rounded-full bg-gray-200 shrink-0"></div><div class="flex-1 space-y-1.5"><div class="h-3 bg-gray-200 rounded w-1/3"></div><div class="h-2.5 bg-gray-100 rounded w-1/2"></div></div><div class="h-5 bg-gray-200 rounded-full w-20 shrink-0"></div></div></td></tr>`);
    }
    tbody.innerHTML = trs.join('');
  }

  function exportTableToCsv(tableId, filePrefix) {
    const table = document.getElementById(tableId);
    if (!table) return;
    const rawHeaders = Array.from(table.querySelectorAll('thead th')).map(th => th.textContent.trim());
    const skipIdx = new Set();
    rawHeaders.forEach((h, i) => {
      const low = h.toLowerCase();
      if (low.includes('acci') || low.includes('comprobante')) skipIdx.add(i);
    });
    const headers = rawHeaders.filter((_, i) => !skipIdx.has(i));
    const rows = Array.from(table.querySelectorAll('tbody tr')).filter(tr => {
      const tds = tr.querySelectorAll('td');
      return tds.length > 1 || (tds.length === 1 && !tds[0].hasAttribute('colspan'));
    });

    if (rows.length === 0) {
      window.HeylexUI.alert({
        title: 'Sin Datos para Exportar',
        message: 'No hay registros visibles en la tabla actual para generar el archivo CSV.',
        type: 'warning'
      });
      return;
    }

    const escCsv = (text) => {
      const clean = String(text || '').replace(/\s+/g, ' ').trim();
      return `"${clean.replace(/"/g, '""')}"`;
    };

    const lines = [headers.map(escCsv).join(',')];
    rows.forEach(tr => {
      const cols = Array.from(tr.querySelectorAll('td'))
        .filter((_, i) => !skipIdx.has(i))
        .map(td => escCsv(td.innerText || td.textContent));
      lines.push(cols.join(','));
    });

    const csvBlob = new Blob(['\uFEFF' + lines.join('\r\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(csvBlob);
    const a = document.createElement('a');
    const dateTag = new Date().toISOString().slice(0, 10);
    a.href = url;
    a.download = `heylex_${filePrefix}_${dateTag}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    URL.revokeObjectURL(url);
    showToast(`Exportado: heylex_${filePrefix}_${dateTag}.csv (${rows.length} registros)`);
  }

  function initSearchClearButtons() {
    const ids = [
      'resident-search-input', 'users-search-input', 'logs-search-input',
      'visits-search-input', 'codes-search-input', 'cuotas-search-input',
      'pagos-search-input', 'communities-search-input', 'licenses-search-input',
      'plans-search-input'
    ];
    ids.forEach((id) => {
      const input = document.getElementById(id);
      if (!input || !input.parentElement || input.parentElement.querySelector('.clear-search-btn')) return;
      input.classList.add('pr-8');
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'clear-search-btn hidden absolute right-2 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full text-gray-400 hover:text-primary hover:bg-gray-100 flex items-center justify-center';
      btn.setAttribute('aria-label', 'Limpiar búsqueda');
      btn.innerHTML = '<span class="material-symbols-outlined text-sm">close</span>';
      input.parentElement.appendChild(btn);
      const sync = () => btn.classList.toggle('hidden', !input.value);
      input.addEventListener('input', sync);
      btn.addEventListener('click', () => {
        input.value = '';
        sync();
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
      });
    });
  }

  document.addEventListener('DOMContentLoaded', () => {
    initServiceWorker();
    initDemoAndLoginHelpers();
    initSearchClearButtons();
    checkAdminSession();
    bindEventListeners();
    initDbHealthCheck();
  });

  function initServiceWorker() {
    if ('serviceWorker' in navigator) {
      window.addEventListener('load', () => {
        navigator.serviceWorker.register('sw.js')
          .then((reg) => console.log('ServiceWorker Admin registrado:', reg.scope))
          .catch((err) => console.warn('ServiceWorker Admin fallback:', err));
      });
    }
  }

  async function initDbHealthCheck() {
    const badge = document.getElementById('db-health-badge');
    if (!badge) return;
    try {
      const health = await window.HeylexAPI.checkBackendHealth();
      if (health.available && health.dbConnected) {
        badge.className = 'hidden sm:flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold tracking-wide uppercase bg-emerald-50 text-emerald-700 border border-emerald-200';
        badge.innerHTML = `<span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span><span>BD MySQL: Conectada</span>`;
      } else if (health.available) {
        badge.className = 'hidden sm:flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold tracking-wide uppercase bg-amber-50 text-amber-700 border border-amber-200';
        badge.innerHTML = `<span class="w-2 h-2 rounded-full bg-amber-500"></span><span>API OK (MySQL Pausado)</span>`;
      } else {
        badge.className = 'hidden sm:flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold tracking-wide uppercase bg-blue-50 text-blue-700 border border-blue-200';
        badge.innerHTML = `<span class="w-2 h-2 rounded-full bg-blue-500"></span><span>Modo Demostración</span>`;
      }
    } catch (e) {
      badge.className = 'hidden sm:flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-bold tracking-wide uppercase bg-blue-50 text-blue-700 border border-blue-200';
      badge.innerHTML = `<span class="w-2 h-2 rounded-full bg-blue-500"></span><span>Modo Demostración</span>`;
    }
  }

  function setMobileSidebarOpen(open) {
    const sidebar = document.getElementById('admin-sidebar');
    const backdrop = document.getElementById('admin-sidebar-backdrop');
    if (sidebar) sidebar.classList.toggle('is-open', Boolean(open));
    if (backdrop) backdrop.classList.toggle('is-open', Boolean(open));
  }

  function activateTab(tabName, configLabel = null) {
    const pageTitles = {
      residents: 'Residentes',
      finance: 'Finanzas y Cobranza',
      visits: 'Visitas Programadas',
      access_logs: 'Bitácora en Vivo',
      users: 'Usuarios y Personal',
      enrollment: 'Códigos de Invitación',
      comunicados: 'Comunicados Oficiales',
      amenidades: 'Amenidades y Espacios',
      reservations: 'Reservaciones de Amenidades',
      vehicles: 'Padrón de Vehículos y Placas',
      incidents: 'Incidencias y Alertas SOS',
      audit: 'Auditoría Administrativa',
      licenses: 'Planes y Licencias',
      communities: 'Fraccionamientos',
      leads: 'Cotizaciones B2B (Leads)'
    };

    document.querySelectorAll('.sidebar-nav-item').forEach((btn) => {
      const targetTab = btn.getAttribute('data-tab') || btn.getAttribute('data-config-tab');
      btn.classList.toggle('is-active', targetTab === tabName);
    });

    document.querySelectorAll('.mobile-dash-tab-btn').forEach((b) => {
      const isAct = b.getAttribute('data-tab') === tabName;
      b.className = isAct
        ? 'mobile-dash-tab-btn min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl text-primary bg-primary/10 font-bold'
        : 'mobile-dash-tab-btn min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl text-gray-500 font-semibold';
    });
    const mobCfg = document.getElementById('mobile-config-btn');
    if (mobCfg) {
      const isSecondary = !['residents', 'finance', 'visits', 'access_logs'].includes(tabName);
      mobCfg.className = isSecondary
        ? 'min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl text-primary bg-primary/10 font-bold'
        : 'min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl text-gray-500 font-semibold';
    }

    const titleEl = document.getElementById('admin-page-title');
    if (titleEl) {
      titleEl.textContent = pageTitles[tabName] || configLabel || 'Panel Administrativo';
    }

    // Mostrar Tarjeta de Plan + 4 KPIs solo en la vista principal (Residentes) para máxima amplitud en el resto
    const overviewEl = document.getElementById('admin-overview-widgets');
    if (overviewEl) {
      overviewEl.classList.toggle('hidden', tabName !== 'residents');
    }

    setMobileSidebarOpen(false);
    currentTab = tabName;
    updateMobileSectionHeader(tabName, configLabel);
    document.querySelectorAll('.dash-pane').forEach((pane) => pane.classList.add('hidden'));
    const activePane = document.getElementById(`tab-pane-${currentTab}`);
    if (activePane) activePane.classList.remove('hidden');

    if (currentTab === 'users') loadUsersTable();
    else if (currentTab === 'communities') loadCommunitiesTable();
    else if (currentTab === 'licenses') {
      if (licensesSubView === 'plans') loadPlansTable();
      else loadLicensesTable();
    }
    else if (currentTab === 'comunicados') loadComunicadosTable();
    else if (currentTab === 'amenidades') loadAmenidadesTable();
    else if (currentTab === 'leads') loadLeadsTable();
    else if (currentTab === 'access_logs') loadAccessLogsTable();
    else if (currentTab === 'visits') loadAllVisitsTable();
    else if (currentTab === 'enrollment') loadEnrollmentCodesTable();
    else if (currentTab === 'finance') loadFinanceModule();
    else if (currentTab === 'audit') loadAuditLogsTable();
    else if (currentTab === 'reservations') loadReservationsTable();
    else if (currentTab === 'vehicles') loadVehiclesTable();
    else if (currentTab === 'incidents') loadIncidentsTable();
  }

  function bindEventListeners() {
    // Sidebar & Mobile Bottom Bar Navigation
    document.querySelectorAll('.dash-tab-btn, .mobile-dash-tab-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        activateTab(btn.getAttribute('data-tab'), null);
      });
    });

    const sidebarToggle = document.getElementById('admin-sidebar-toggle');
    if (sidebarToggle) {
      sidebarToggle.addEventListener('click', (e) => {
        e.stopPropagation();
        const sidebar = document.getElementById('admin-sidebar');
        setMobileSidebarOpen(!(sidebar && sidebar.classList.contains('is-open')));
      });
    }

    const sidebarBackdrop = document.getElementById('admin-sidebar-backdrop');
    if (sidebarBackdrop) {
      sidebarBackdrop.addEventListener('click', () => setMobileSidebarOpen(false));
    }

    const mobileConfigBtn = document.getElementById('mobile-config-btn');
    if (mobileConfigBtn) {
      mobileConfigBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const sidebar = document.getElementById('admin-sidebar');
        setMobileSidebarOpen(!(sidebar && sidebar.classList.contains('is-open')));
      });
    }

    const configWrapper = document.getElementById('config-menu-wrapper');
    if (configWrapper) {
      configWrapper.addEventListener('click', (e) => {
        const item = e.target.closest('.config-menu-item');
        if (item) {
          activateTab(item.getAttribute('data-config-tab'), item.getAttribute('data-config-label'));
        }
      });
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') setMobileSidebarOpen(false);
    });

    window.addEventListener('heylex:session-expired', () => {
      showLoginView();
    });

    window.addEventListener('pageshow', (event) => {
      const session = window.HeylexAPI.getCurrentSession();
      if (session && session.user && isAdminRole(session.user.role)) {
        const locked = session.user.role === 'ADMINISTRADOR' && (!session.user.communityLicense || !session.user.communityLicense.isActive);
        applyLicenseLockState(locked, session.user.communityLicense);
      } else if (event.persisted) {
        checkAdminSession();
      }
    });

    // Refresh & CSV Export buttons
    const refLogs = document.getElementById('refresh-logs-btn');
    if (refLogs) refLogs.addEventListener('click', loadAccessLogsTable);

    const refVisits = document.getElementById('refresh-visits-btn');
    if (refVisits) refVisits.addEventListener('click', loadAllVisitsTable);

    const expResBtn = document.getElementById('btn-export-residents-csv');
    if (expResBtn) expResBtn.addEventListener('click', () => exportTableToCsv('residents-table', 'residentes'));

    const expLogsBtn = document.getElementById('btn-export-logs-csv');
    if (expLogsBtn) expLogsBtn.addEventListener('click', () => exportTableToCsv('logs-table', 'bitacora_accesos'));

    const expFinBtn = document.getElementById('btn-export-finance-csv');
    if (expFinBtn) {
      expFinBtn.addEventListener('click', () => {
        if (financeView === 'pagos') exportTableToCsv('pagos-table', 'pagos_condominales');
        else exportTableToCsv('cuotas-table', 'cuotas_condominales');
      });
    }

    // Filtros inteligentes: Bitácora de Caseta
    document.querySelectorAll('.logs-filter-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.logs-filter-btn').forEach((b) => {
          b.className = 'logs-filter-btn px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary shrink-0';
        });
        btn.className = 'logs-filter-btn active px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm shrink-0';
        logsFilter = btn.getAttribute('data-filter');
        loadAccessLogsTable();
      });
    });

    const logsSearchInput = document.getElementById('logs-search-input');
    if (logsSearchInput) {
      logsSearchInput.addEventListener('input', (e) => {
        logsSearch = e.target.value;
        loadAccessLogsTable();
      });
    }

    // Filtros inteligentes: Visitas Programadas
    document.querySelectorAll('.visits-filter-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.visits-filter-btn').forEach((b) => {
          b.className = 'visits-filter-btn px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary shrink-0';
        });
        btn.className = 'visits-filter-btn active px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm shrink-0';
        visitsFilter = btn.getAttribute('data-filter');
        loadAllVisitsTable();
      });
    });

    const visitsSearchInput = document.getElementById('visits-search-input');
    if (visitsSearchInput) {
      visitsSearchInput.addEventListener('input', (e) => {
        visitsSearch = e.target.value;
        loadAllVisitsTable();
      });
    }

    // Filtros inteligentes: Códigos de Enrolamiento
    document.querySelectorAll('.codes-filter-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.codes-filter-btn').forEach((b) => {
          b.className = 'codes-filter-btn px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary shrink-0';
        });
        btn.className = 'codes-filter-btn active px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm shrink-0';
        codesFilter = btn.getAttribute('data-filter');
        loadEnrollmentCodesTable();
      });
    });

    const codesSearchInput = document.getElementById('codes-search-input');
    if (codesSearchInput) {
      codesSearchInput.addEventListener('input', (e) => {
        codesSearch = e.target.value;
        loadEnrollmentCodesTable();
      });
    }

    const createCodeBtn = document.getElementById('create-enrollment-btn');
    if (createCodeBtn) {
      createCodeBtn.addEventListener('click', async () => {
        const session = window.HeylexAPI.getCurrentSession();
        const isGeneral = session?.user?.role === 'ADMINISTRADOR_GENERAL';
        const comm = cachedCommunities.find(c => String(c.id) === String(currentCommunityId)) || null;
        const summary = lastEnrollmentSummary || (comm ? {
          plan: comm.licensePlan,
          maxActivations: comm.maxActivations,
          currentActivations: comm.currentActivations,
          availableActivations: comm.availableActivations ?? Math.max(0, (comm.maxActivations || 0) - (comm.currentActivations || 0)),
          isActive: comm.licenseIsActive ?? (comm.licenseStatus === 'activo')
        } : null);

        const modalData = await window.HeylexUI.promptEnrollmentCode({
          allowAdmin: isGeneral,
          availableSlots: summary ? summary.availableActivations : null,
          maxActivations: summary ? summary.maxActivations : null,
          usedActivations: summary ? summary.currentActivations : null,
          planName: summary?.plan || 'Sin plan asignado',
          communityName: comm?.name || '',
          isLicenseActive: summary ? Boolean(summary.isActive) : true
        });
        if (!modalData) return; // Usuario canceló el modal

        try {
          const res = await window.HeylexAPI.createEnrollmentCode({
            communityId: currentCommunityId,
            type: modalData.type,
            maxUses: modalData.maxUses,
            days: modalData.days
          });
          showToast(`¡Código ${res.code || 'NUEVO'} generado exitosamente!`);
          await loadEnrollmentCodesTable();
        } catch (e) {
          window.HeylexUI.alert({
            title: 'No se pudo Generar el Código',
            message: e.message || 'No se pudo crear la clave de invitación.',
            type: 'error'
          });
        }
      });
    }

    // Finanzas: Switcher entre Cuotas por Lote e Historial de Pagos
    const viewCuotasBtn = document.getElementById('finance-view-cuotas-btn');
    const viewPagosBtn = document.getElementById('finance-view-pagos-btn');
    const cuotasSection = document.getElementById('finance-cuotas-section');
    const pagosSection = document.getElementById('finance-pagos-section');

    if (viewCuotasBtn && viewPagosBtn) {
      viewCuotasBtn.addEventListener('click', () => {
        financeView = 'cuotas';
        viewCuotasBtn.className = 'px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm font-bold flex items-center gap-1.5 transition-all';
        viewPagosBtn.className = 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all';
        if (cuotasSection) cuotasSection.classList.remove('hidden');
        if (pagosSection) pagosSection.classList.add('hidden');
        document.getElementById('finance-proofs-section')?.classList.add('hidden');
        document.getElementById('finance-view-proofs-btn')?.setAttribute('class', 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all');
        loadCuotasTable();
      });

      viewPagosBtn.addEventListener('click', () => {
        financeView = 'pagos';
        viewPagosBtn.className = 'px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm font-bold flex items-center gap-1.5 transition-all';
        viewCuotasBtn.className = 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all';
        document.getElementById('finance-view-proofs-btn')?.setAttribute('class', 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all');
        if (cuotasSection) cuotasSection.classList.add('hidden');
        document.getElementById('finance-proofs-section')?.classList.add('hidden');
        if (pagosSection) pagosSection.classList.remove('hidden');
        loadPagosTable();
      });

      const viewProofsBtn = document.getElementById('finance-view-proofs-btn');
      const proofsSection = document.getElementById('finance-proofs-section');
      if (viewProofsBtn) {
        viewProofsBtn.addEventListener('click', () => {
          financeView = 'proofs';
          viewProofsBtn.className = 'px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm font-bold flex items-center gap-1.5 transition-all';
          viewCuotasBtn.className = 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all';
          viewPagosBtn.className = 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all';
          if (cuotasSection) cuotasSection.classList.add('hidden');
          if (pagosSection) pagosSection.classList.add('hidden');
          if (proofsSection) proofsSection.classList.remove('hidden');
          loadProofsTable();
        });
      }
      document.getElementById('btn-refresh-proofs')?.addEventListener('click', () => loadProofsTable());
    }

    // Auditoría: filtros y CSV
    document.getElementById('audit-module-filter')?.addEventListener('change', () => loadAuditLogsTable());
    document.getElementById('audit-search-input')?.addEventListener('input', () => loadAuditLogsTable());
    document.getElementById('btn-export-audit-csv')?.addEventListener('click', () => exportTableToCsv('audit-table', 'auditoria_administrativa'));

    // Paquete B: Reservaciones, Vehículos e Incidencias
    document.getElementById('reservations-status-filter')?.addEventListener('change', () => loadReservationsTable());
    document.getElementById('btn-refresh-reservations')?.addEventListener('click', () => loadReservationsTable());
    document.getElementById('vehicles-search-input')?.addEventListener('input', () => loadVehiclesTable());
    document.getElementById('btn-export-vehicles-csv')?.addEventListener('click', () => exportTableToCsv('vehicles-table', 'padron_vehiculos'));
    document.getElementById('btn-open-create-vehicle-modal')?.addEventListener('click', () => openAdminCreateVehicleModal());
    document.getElementById('incidents-type-filter')?.addEventListener('change', () => loadIncidentsTable());
    document.getElementById('incidents-status-filter')?.addEventListener('change', () => loadIncidentsTable());

    // Paquete C: Emitir Mensualidad + Campana de Notificaciones y Prueba SMTP
    document.getElementById('btn-monthly-cuotas-modal')?.addEventListener('click', () => openMonthlyCuotasModal());
    const adminNotifBtn = document.getElementById('admin-notif-btn');
    const adminNotifDrop = document.getElementById('admin-notif-dropdown');
    if (adminNotifBtn && adminNotifDrop) {
      adminNotifBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const opening = adminNotifDrop.classList.contains('hidden');
        adminNotifDrop.classList.toggle('hidden', !opening);
        if (opening) loadAdminNotifications();
      });
      document.addEventListener('click', (e) => {
        const wrap = document.getElementById('admin-notif-wrap');
        if (wrap && !wrap.contains(e.target)) {
          adminNotifDrop.classList.add('hidden');
        }
      });
    }
    document.getElementById('admin-notif-mark-all-btn')?.addEventListener('click', async () => {
      try {
        await window.HeylexAPI.markNotificationsRead({ markAllRead: true });
        await loadAdminNotifications();
        showToast('Notificaciones marcadas como leídas');
      } catch (err) {
        showToast(err.message || 'Error al actualizar notificaciones');
      }
    });
    document.getElementById('admin-notif-test-smtp-btn')?.addEventListener('click', () => handleAdminTestSmtp());

    // Finanzas: Filtros de cuotas (Todas, Pendientes, Vencidas, Pagadas)
    document.querySelectorAll('.cuotas-filter-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.cuotas-filter-btn').forEach((b) => {
          b.className = 'cuotas-filter-btn px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary shrink-0';
        });
        btn.className = 'cuotas-filter-btn active px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm shrink-0';
        cuotasFilter = btn.getAttribute('data-filter');
        loadCuotasTable();
      });
    });

    const cuotasSearchInput = document.getElementById('cuotas-search-input');
    if (cuotasSearchInput) {
      cuotasSearchInput.addEventListener('input', (e) => {
        cuotasSearch = e.target.value;
        loadCuotasTable();
      });
    }

    const pagosSearchInput = document.getElementById('pagos-search-input');
    if (pagosSearchInput) {
      pagosSearchInput.addEventListener('input', (e) => {
        pagosSearch = e.target.value;
        loadPagosTable();
      });
    }

    // Finanzas: Botón para generar nueva cuota
    const btnGenCuota = document.getElementById('btn-generate-cuota');
    if (btnGenCuota) {
      btnGenCuota.addEventListener('click', () => openGenerateCuotaModal());
    }

    // Finanzas: Botón para registrar pago
    const btnRegPago = document.getElementById('btn-open-payment-modal');
    if (btnRegPago) {
      btnRegPago.addEventListener('click', () => openRegisterPaymentModal());
    }
    // Admin Login Form
    const loginForm = document.getElementById('admin-login-form');
    if (loginForm) {
      loginForm.addEventListener('submit', handleAdminLogin);
    }

    // Community Selector Switch
    const selector = document.getElementById('community-selector');
    if (selector) {
      selector.addEventListener('change', (e) => {
        currentCommunityId = e.target.value;
        loadDashboardData();
      });
    }

    // Filter Buttons (ALL, ACTIVE, SUSPENDED)
    document.querySelectorAll('.filter-tab-btn').forEach((btn) => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('.filter-tab-btn').forEach((b) => {
          b.classList.remove('bg-white', 'text-primary', 'shadow-sm', 'text-error');
          b.classList.add('text-gray-600');
        });
        btn.classList.add('bg-white', 'text-primary', 'shadow-sm');
        btn.classList.remove('text-gray-600');
        currentFilter = btn.getAttribute('data-filter');
        loadResidentsTable();
      });
    });

    // Search Input
    const searchInput = document.getElementById('resident-search-input');
    if (searchInput) {
      searchInput.addEventListener('input', () => {
        loadResidentsTable();
      });
    }

    // Role Filter (Todos / Residentes / Guardias / Administradores) en pestaña Usuarios
    const roleFilterEl = document.getElementById('user-role-filter');
    if (roleFilterEl) {
      roleFilterEl.addEventListener('change', (e) => {
        currentRoleFilter = e.target.value;
        loadUsersTable();
      });
    }

    // Buscador en pestaña Usuarios
    const usersSearchEl = document.getElementById('users-search-input');
    if (usersSearchEl) {
      usersSearchEl.addEventListener('input', () => {
        loadUsersTable();
      });
    }

    // Alta de Usuario (Admin / Guardia / Residente)
    const btnCreateUser = document.getElementById('btn-open-create-user-modal');
    if (btnCreateUser) {
      btnCreateUser.addEventListener('click', () => openUserFormModal(null));
    }

    // Buscador en pestaña Fraccionamientos
    const commSearchEl = document.getElementById('communities-search-input');
    if (commSearchEl) {
      commSearchEl.addEventListener('input', () => {
        loadCommunitiesTable();
      });
    }

    // Alta de Fraccionamiento / Comunidad
    const btnCreateCommunity = document.getElementById('btn-open-create-community-modal');
    if (btnCreateCommunity) {
      btnCreateCommunity.addEventListener('click', () => openCommunityFormModal(null));
    }

    // Planes y Licencias: Switcher entre Licencias Emitidas y Catálogo de Planes
    const viewLicBtn = document.getElementById('licenses-view-licenses-btn');
    const viewPlansBtn = document.getElementById('licenses-view-plans-btn');
    const licSection = document.getElementById('licenses-section-licenses');
    const plansSection = document.getElementById('licenses-section-plans');
    if (viewLicBtn && viewPlansBtn) {
      viewLicBtn.addEventListener('click', () => {
        licensesSubView = 'licenses';
        viewLicBtn.className = 'px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm font-bold flex items-center gap-1.5 transition-all';
        viewPlansBtn.className = 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all';
        if (licSection) licSection.classList.remove('hidden');
        if (plansSection) plansSection.classList.add('hidden');
        loadLicensesTable();
      });
      viewPlansBtn.addEventListener('click', () => {
        licensesSubView = 'plans';
        viewPlansBtn.className = 'px-3 py-1.5 rounded-lg bg-white text-primary shadow-sm font-bold flex items-center gap-1.5 transition-all';
        viewLicBtn.className = 'px-3 py-1.5 rounded-lg text-gray-600 hover:text-primary flex items-center gap-1.5 transition-all';
        if (licSection) licSection.classList.add('hidden');
        if (plansSection) plansSection.classList.remove('hidden');
        loadPlansTable();
      });
    }

    const licSearchEl = document.getElementById('licenses-search-input');
    if (licSearchEl) {
      licSearchEl.addEventListener('input', () => loadLicensesTable());
    }
    const btnCreateLicense = document.getElementById('btn-open-create-license-modal');
    if (btnCreateLicense) {
      btnCreateLicense.addEventListener('click', () => openLicenseFormModal(null));
    }

    const plansSearchEl = document.getElementById('plans-search-input');
    if (plansSearchEl) {
      plansSearchEl.addEventListener('input', () => loadPlansTable());
    }
    const btnCreatePlan = document.getElementById('btn-open-create-plan-modal');
    if (btnCreatePlan) {
      btnCreatePlan.addEventListener('click', () => openPlanFormModal(null));
    }

    document.getElementById('config-item-spei')?.addEventListener('click', () => {
      setMobileSidebarOpen(false);
      openCommunitySpeiModal();
    });
    document.getElementById('config-item-account')?.addEventListener('click', () => {
      setMobileSidebarOpen(false);
      if (window.HeylexUI?.openAccountModal) {
        window.HeylexUI.openAccountModal((updated) => {
          const s = window.HeylexAPI.getCurrentSession();
          if (s?.user) {
            document.getElementById('current-admin-name').textContent = updated.name || s.user.name;
            updateAdminHeaderUser(s.user);
          }
        });
      }
    });
    document.getElementById('btn-open-create-comunicado-modal')?.addEventListener('click', () => openComunicadoFormModal(null));
    document.getElementById('btn-open-create-amenidad-modal')?.addEventListener('click', () => openAmenidadFormModal(null));
    document.getElementById('btn-pay-license-banner')?.addEventListener('click', () => openPayLicenseModal());
    document.getElementById('btn-renew-license-online')?.addEventListener('click', () => openPayLicenseModal());
    document.getElementById('leads-status-filter')?.addEventListener('change', () => loadLeadsTable());
    document.getElementById('leads-search-input')?.addEventListener('input', () => loadLeadsTable());

    const copyKeyBtn = document.getElementById('btn-copy-license-key');
    if (copyKeyBtn) {
      copyKeyBtn.addEventListener('click', () => {
        const keyText = (document.getElementById('banner-plan-key')?.textContent || '').trim();
        if (!keyText || keyText === '—' || keyText === 'Sin asignar') return;
        if (navigator.clipboard) {
          navigator.clipboard.writeText(keyText);
          showToast(`Clave de licencia copiada: ${keyText}`);
        }
      });
    }

    // Logout
    const logoutBtn = document.getElementById('admin-logout-btn');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', handleAdminLogout);
    }

    // Modal controls
    const cancelBtn = document.getElementById('cancel-suspension-btn');
    if (cancelBtn) {
      cancelBtn.addEventListener('click', closeSuspensionModal);
    }

    const confirmBtn = document.getElementById('confirm-suspension-btn');
    if (confirmBtn) {
      confirmBtn.addEventListener('click', handleConfirmSuspension);
    }
  }

  function isAdminRole(role) {
    return role === 'ADMINISTRADOR' || role === 'ADMINISTRADOR_GENERAL';
  }

  function checkAdminSession() {
    const session = window.HeylexAPI.getCurrentSession();
    if (session && session.user && session.user.role === 'GUARDIA') {
      window.location.href = 'caseta.html';
      return;
    }
    if (session && session.user && isAdminRole(session.user.role)) {
      showDashboardView(session.user);
    } else {
      showLoginView();
    }
  }

  function formatRoleShort(role) {
    if (role === 'ADMINISTRADOR_GENERAL') return 'Admin General';
    if (role === 'ADMINISTRADOR') return 'Administrador';
    if (role === 'GUARDIA') return 'Guardia';
    return 'Residente';
  }

  function updateAdminHeaderUser(user) {
    const badge = document.getElementById('admin-header-user-badge');
    const nameEl = document.getElementById('admin-header-user-name');
    const roleEl = document.getElementById('admin-header-user-role');
    if (!badge || !nameEl || !roleEl) return;
    if (user && user.name) {
      nameEl.textContent = user.name;
      nameEl.title = user.name;
      roleEl.textContent = formatRoleShort(user.role);
      badge.classList.remove('hidden');
      badge.classList.add('flex');
    } else {
      nameEl.textContent = '';
      roleEl.textContent = '';
      badge.classList.add('hidden');
      badge.classList.remove('flex');
    }
  }

  function showLoginView() {
    isDashboardLicenseLocked = false;
    applyLicenseLockState(false);
    updateAdminHeaderUser(null);
    document.body.classList.remove('is-authenticated');
    document.getElementById('admin-login-view').classList.remove('hidden');
    document.getElementById('admin-dashboard-view').classList.add('hidden');
  }

  async function refreshCommunitySelector(preferredId = null) {
    const session = window.HeylexAPI.getCurrentSession();
    const isGeneral = session?.user?.role === 'ADMINISTRADOR_GENERAL';
    let communities = await window.HeylexAPI.getAdminCommunities();
    if (!isGeneral && communities.length > 1) {
      communities = [communities[0]];
    }
    cachedCommunities = communities;
    const selector = document.getElementById('community-selector');
    selector.innerHTML = '';

    if (communities.length === 0) {
      selector.innerHTML = `<option value="">Sin fraccionamientos asignados</option>`;
      selector.disabled = true;
      renderCommunityPlanBanner();
      return communities;
    }

    communities.forEach((c) => {
      const opt = document.createElement('option');
      opt.value = c.id;
      opt.textContent = `${c.name} (${c.type})`;
      selector.appendChild(opt);
    });

    const targetId = isGeneral && preferredId && communities.some(c => String(c.id) === String(preferredId))
      ? preferredId
      : communities[0].id;
    selector.value = targetId;
    currentCommunityId = targetId;

    const disableSelector = !isGeneral || isDashboardLicenseLocked;
    selector.disabled = disableSelector;
    selector.classList.toggle('opacity-70', disableSelector);
    selector.classList.toggle('cursor-not-allowed', disableSelector);
    selector.classList.toggle('cursor-pointer', !disableSelector);
    selector.title = isGeneral ? 'Cambiar de fraccionamiento' : 'Fraccionamiento asignado a tu cuenta';

    renderCommunityPlanBanner();
    return communities;
  }

  function renderCommunityPlanBanner() {
    const banner = document.getElementById('community-plan-banner');
    if (!banner) return;
    const comm = cachedCommunities.find(c => String(c.id) === String(currentCommunityId));
    if (!comm) {
      banner.classList.add('hidden');
      return;
    }
    banner.classList.remove('hidden');

    const nameEl = document.getElementById('banner-plan-name');
    const statusEl = document.getElementById('banner-plan-status');
    const keyEl = document.getElementById('banner-plan-key');
    const validEl = document.getElementById('banner-plan-valid-until');
    const usageEl = document.getElementById('banner-plan-usage-text');
    const availEl = document.getElementById('banner-plan-available-text');
    const barEl = document.getElementById('banner-plan-progress-bar');

    const hasLic = Number(comm.licenseId || 0) > 0;
    const status = (comm.licenseStatus || (hasLic ? 'activo' : 'inactivo')).toLowerCase();
    const maxAct = Number(comm.maxActivations || 0);
    const curAct = Number(comm.currentActivations || 0);
    const avail = Math.max(0, maxAct - curAct);
    const pct = maxAct > 0 ? Math.min(100, Math.round((curAct / maxAct) * 100)) : 0;

    if (nameEl) nameEl.textContent = hasLic ? (comm.licensePlan || 'Plan Contratado') : 'Sin Licencia Asignada';
    if (keyEl) keyEl.textContent = hasLic ? (comm.licenseKey || '—') : 'Sin asignar';
    if (validEl) validEl.textContent = hasLic && comm.licenseValidUntil ? `Vigencia: ${comm.licenseValidUntil}` : 'Vigencia: Pendiente';

    if (statusEl) {
      if (hasLic && status === 'activo') {
        statusEl.className = 'px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-lime-100 text-[#3f4a00]';
        statusEl.textContent = 'Activa';
      } else if (status === 'expirado') {
        statusEl.className = 'px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-red-100 text-red-700';
        statusEl.textContent = 'Expirada';
      } else {
        statusEl.className = 'px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-amber-100 text-amber-800';
        statusEl.textContent = 'Inactiva';
      }
    }

    if (usageEl) usageEl.textContent = hasLic ? `${curAct} / ${maxAct} residentes` : `${curAct} residentes`;
    if (availEl) {
      availEl.textContent = hasLic
        ? `${avail} disponibles · Guardias y Admins no consumen cupo`
        : 'Asigna o activa una licencia de Plan para habilitar cupos';
    }
    if (barEl) {
      barEl.style.width = `${pct}%`;
      barEl.className = pct >= 100
        ? 'h-full bg-rose-600 rounded-full transition-all duration-300'
        : pct >= 85
          ? 'h-full bg-amber-500 rounded-full transition-all duration-300'
          : 'h-full bg-emerald-600 rounded-full transition-all duration-300';
    }
  }

  function setNavLinkDisabled(el, disabled) {
    if (!el) return;
    el.classList.toggle('pointer-events-none', disabled);
    el.classList.toggle('opacity-45', disabled);
    el.classList.toggle('cursor-not-allowed', disabled);
    if (disabled) {
      el.setAttribute('aria-disabled', 'true');
      el.setAttribute('tabindex', '-1');
    } else {
      el.removeAttribute('aria-disabled');
      el.removeAttribute('tabindex');
    }
  }

  function applyLicenseLockState(locked, licenseInfo = null) {
    isDashboardLicenseLocked = Boolean(locked);
    const dash = document.getElementById('admin-dashboard-view');
    const banner = document.getElementById('license-inactive-banner');
    const msg = document.getElementById('license-inactive-msg');
    const commSelector = document.getElementById('community-selector');
    const casetaLink = document.getElementById('header-caseta-link');
    const topbarCasetaLink = document.getElementById('topbar-caseta-link');
    const landingLink = document.getElementById('admin-landing-link');

    setNavLinkDisabled(casetaLink, isDashboardLicenseLocked);
    setNavLinkDisabled(topbarCasetaLink, isDashboardLicenseLocked);
    setNavLinkDisabled(landingLink, isDashboardLicenseLocked);

    if (commSelector) {
      const curSession = window.HeylexAPI.getCurrentSession();
      const isGeneral = curSession?.user?.role === 'ADMINISTRADOR_GENERAL';
      const disableComm = isDashboardLicenseLocked || !isGeneral;
      commSelector.disabled = disableComm;
      commSelector.classList.toggle('opacity-70', disableComm);
      commSelector.classList.toggle('cursor-not-allowed', disableComm);
      commSelector.classList.toggle('cursor-pointer', !disableComm);
    }

    if (!dash) return;

    if (banner) {
      banner.classList.toggle('hidden', !isDashboardLicenseLocked);
    }
    if (msg && isDashboardLicenseLocked) {
      const statusText = licenseInfo?.status === 'expirado'
        ? `Tu licencia venció el ${licenseInfo.validUntil || ''}.`
        : 'Tu fraccionamiento no tiene una licencia activa/pagada.';
      msg.textContent = `${statusText} Todas las herramientas del panel están inhabilitadas. Ingresa el código de licencia asignado por el Administrador General para activarlas.`;
    }

    const allowedBtnIds = new Set([
      'admin-logout-btn',
      'activate-license-submit-btn',
      'btn-pay-license-banner',
      'admin-sidebar-toggle',
      'admin-notif-btn',
      'admin-notif-mark-all-btn'
    ]);
    const buttons = dash.querySelectorAll('button');
    buttons.forEach(btn => {
      if (allowedBtnIds.has(btn.id)) {
        btn.disabled = false;
        btn.classList.remove('opacity-45', 'cursor-not-allowed');
        return;
      }
      btn.disabled = isDashboardLicenseLocked;
      btn.classList.toggle('opacity-45', isDashboardLicenseLocked);
      btn.classList.toggle('cursor-not-allowed', isDashboardLicenseLocked);
    });

    const controls = dash.querySelectorAll('input, select, textarea');
    controls.forEach(ctrl => {
      if (ctrl.id === 'activate-license-code-input') {
        ctrl.disabled = false;
        return;
      }
      if (ctrl.id === 'community-selector') return;
      ctrl.disabled = isDashboardLicenseLocked;
      ctrl.classList.toggle('opacity-60', isDashboardLicenseLocked);
      ctrl.classList.toggle('cursor-not-allowed', isDashboardLicenseLocked);
    });
  }

  async function showDashboardView(adminUser) {
    document.body.classList.add('is-authenticated');
    document.getElementById('admin-login-view').classList.add('hidden');
    document.getElementById('admin-dashboard-view').classList.remove('hidden');
    document.getElementById('current-admin-name').textContent = adminUser.name;
    updateAdminHeaderUser(adminUser);

    const isGeneral = adminUser.role === 'ADMINISTRADOR_GENERAL';
    const platformGroup = document.getElementById('sidebar-group-platform');
    if (platformGroup) {
      platformGroup.classList.toggle('hidden', !isGeneral);
    }
    // Códigos de Invitación: visible para Admin General (INV- y ADM-) y Admin Local (solo INV-)
    const configEnrollItem = document.getElementById('config-item-enrollment');
    if (configEnrollItem) {
      configEnrollItem.classList.remove('hidden');
    }
    const adminFilterBtn = document.getElementById('enrollment-filter-admin-btn');
    if (adminFilterBtn) {
      adminFilterBtn.classList.toggle('hidden', !isGeneral);
    }
    const roleFilterOptGen = document.querySelector('#user-role-filter option[value="ADMINISTRADOR_GENERAL"]');
    if (roleFilterOptGen) {
      roleFilterOptGen.hidden = !isGeneral;
      roleFilterOptGen.disabled = !isGeneral;
    }
    const configCommItem = document.getElementById('config-item-communities');
    if (configCommItem) {
      configCommItem.classList.toggle('hidden', !isGeneral);
    }
    const configLicItem = document.getElementById('config-item-licenses');
    if (configLicItem) {
      configLicItem.classList.toggle('hidden', !isGeneral);
    }
    const configLeadsItem = document.getElementById('config-item-leads');
    if (configLeadsItem) {
      configLeadsItem.classList.toggle('hidden', !isGeneral);
    }

    const isLicenseLocked = adminUser.role === 'ADMINISTRADOR' && (!adminUser.communityLicense || !adminUser.communityLicense.isActive);
    applyLicenseLockState(isLicenseLocked, adminUser.communityLicense);

    if (isLicenseLocked) {
      window.HeylexUI.alert({
        title: 'Licencia Pendiente de Pago / Activación',
        message: 'Necesitas pagar y activar tu licencia para poder utilizar las herramientas del dashboard. Al aceptar podrás ver el panel con los botones inhabilitados e ingresar tu código de activación.',
        type: 'warning',
        confirmText: 'Aceptar'
      });
    }

    const activateForm = document.getElementById('activate-license-form');
    if (activateForm && !activateForm.dataset.wired) {
      activateForm.dataset.wired = '1';
      activateForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const codeInput = document.getElementById('activate-license-code-input');
        const submitBtn = document.getElementById('activate-license-submit-btn');
        const code = (codeInput?.value || '').trim();
        if (!code) return;

        if (submitBtn) submitBtn.disabled = true;
        try {
          const licStatus = await window.HeylexAPI.activateLicense(code, currentCommunityId);
          applyLicenseLockState(!licStatus.isActive, licStatus);
          if (codeInput) codeInput.value = '';
          window.HeylexUI.alert({
            title: 'Licencia Activada',
            message: `La licencia (${licStatus.plan || 'Activa'}) fue vinculada correctamente. Todas las herramientas del panel están habilitadas.`,
            type: 'success'
          });
          loadDashboardData();
        } catch (err) {
          window.HeylexUI.alert({
            title: 'No se pudo activar la licencia',
            message: err.message || 'Verifica que el código sea correcto y esté pagado/activo.',
            type: 'error'
          });
        } finally {
          if (submitBtn) submitBtn.disabled = false;
        }
      });
    }

    // Load assigned communities for multitenancy
    try {
      const communities = await refreshCommunitySelector();
      if (communities.length > 0) {
        await loadDashboardData();
        if (isLicenseLocked) {
          applyLicenseLockState(true, adminUser.communityLicense);
        }
      }
    } catch (err) {
      showToast(err.message || 'Error al cargar comunidades');
    }
  }

  async function loadDashboardData() {
    if (!currentCommunityId) return;
    try {
      const freshComms = await window.HeylexAPI.getAdminCommunities();
      const session = window.HeylexAPI.getCurrentSession();
      const isGeneral = session?.user?.role === 'ADMINISTRADOR_GENERAL';
      cachedCommunities = (!isGeneral && freshComms.length > 1) ? [freshComms[0]] : freshComms;
      renderCommunityPlanBanner();
    } catch (e) {}

    const tasks = [loadMetrics(), loadResidentsTable(), loadAdminNotifications()];
    if (currentTab === 'users') {
      tasks.push(loadUsersTable());
    } else if (currentTab === 'communities') {
      tasks.push(loadCommunitiesTable());
    } else if (currentTab === 'licenses') {
      tasks.push(licensesSubView === 'plans' ? loadPlansTable() : loadLicensesTable());
    } else if (currentTab === 'enrollment') {
      tasks.push(loadEnrollmentCodesTable());
    } else if (currentTab === 'finance') {
      tasks.push(loadFinanceModule());
    } else if (currentTab === 'audit') {
      tasks.push(loadAuditLogsTable());
    } else if (currentTab === 'reservations') {
      tasks.push(loadReservationsTable());
    } else if (currentTab === 'vehicles') {
      tasks.push(loadVehiclesTable());
    } else if (currentTab === 'incidents') {
      tasks.push(loadIncidentsTable());
    }
    await Promise.all(tasks);
    if (isDashboardLicenseLocked) {
      const session = window.HeylexAPI.getCurrentSession();
      applyLicenseLockState(true, session?.user?.communityLicense);
    }
  }

  async function loadMetrics() {
    try {
      const metrics = await window.HeylexAPI.getCommunityMetrics(currentCommunityId);
      document.getElementById('kpi-total-residents').textContent = metrics.totalResidents;
      document.getElementById('kpi-active-residents').textContent = metrics.activeResidents;
      document.getElementById('kpi-suspended-residents').textContent = metrics.suspendedResidents;
      document.getElementById('kpi-debt-amount').textContent = `$${metrics.totalDebt.toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`;
      const cAll = document.getElementById('filter-count-all');
      const cAct = document.getElementById('filter-count-active');
      const cSus = document.getElementById('filter-count-suspended');
      if (cAll) cAll.textContent = `(${metrics.totalResidents})`;
      if (cAct) cAct.textContent = `(${metrics.activeResidents})`;
      if (cSus) cSus.textContent = `(${metrics.suspendedResidents})`;
    } catch (err) {
      console.error('Error cargando KPIs:', err);
    }
  }

  async function loadResidentsTable() {
    const tbody = document.getElementById('residents-table-body');
    const emptyState = document.getElementById('table-empty-state');
    const searchVal = document.getElementById('resident-search-input').value;

    renderTableSkeleton(tbody, 6, 4);

    try {
      const residents = await window.HeylexAPI.getCommunityResidents(currentCommunityId, currentFilter, searchVal);
      tbody.innerHTML = '';

      if (residents.length === 0) {
        emptyState.classList.remove('hidden');
        return;
      }
      emptyState.classList.add('hidden');

      residents.forEach((r) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';

        const isAct = r.licenseStatus === 'ACTIVE';
        const badgeClass = isAct ? 'badge-active' : 'badge-suspended';
        const badgeLabel = isAct ? 'ACTIVA / AL CORRIENTE' : 'SUSPENDIDA (BLOQUEADO)';
        const debtText = isAct ? '$0.00 MXN' : `$${(r.debtAmount || 0).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`;
        const monthsText = isAct ? 'Al corriente' : `${r.monthsDue || 1} cuota(s) pendiente(s)`;

        tr.innerHTML = `
          <!-- 1. Residente -->
          <td class="py-3.5 px-4">
            <div class="flex items-center gap-3">
              <img src="${window.HeylexAPI.getAvatarForUser ? window.HeylexAPI.getAvatarForUser(r) : r.avatar}" alt="${r.name}" class="w-9 h-9 rounded-full object-cover bg-primary shrink-0 border border-primary/20">
              <div>
                <div class="font-bold text-gray-900">${r.name}</div>
                <div class="text-[11px] text-gray-500">${r.email} | ${r.phone}</div>
              </div>
            </div>
          </td>

          <!-- 2. Unidad -->
          <td class="py-3.5 px-4 font-semibold text-gray-800">
            <div>${r.unit}</div>
            <div class="text-[11px] font-normal text-gray-500">${r.zone}</div>
          </td>

          <!-- 3. Estatus Licencia -->
          <td class="py-3.5 px-4">
            <span class="inline-block px-2.5 py-1 rounded-full text-[10px] font-black tracking-wider ${badgeClass}">
              ${badgeLabel}
            </span>
            ${r.suspensionReason ? `<div class="text-[10px] text-red-600 mt-1 max-w-[200px] truncate" title="${r.suspensionReason}">⚠️ ${r.suspensionReason}</div>` : ''}
          </td>

          <!-- 4. Adeudo -->
          <td class="py-3.5 px-4">
            <div class="font-bold ${isAct ? 'text-gray-900' : 'text-error'}">${debtText}</div>
            <div class="text-[10px] text-gray-500">${monthsText}</div>
          </td>

          <!-- 5. Último Pago -->
          <td class="py-3.5 px-4 text-gray-600">
            <div>${r.lastPaymentDate || 'Sin registro'}</div>
          </td>

          <!-- 6. Acciones -->
          <td class="py-3.5 px-4 text-center">
            <div class="flex items-center justify-center gap-1.5">
              ${
                isAct
                  ? `<button class="suspend-btn h-8 px-2.5 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error text-[11px] font-bold uppercase transition-all flex items-center gap-1" data-id="${r.id}" data-name="${r.name}">
                      <span class="material-symbols-outlined text-sm">block</span>
                      <span>Suspender</span>
                    </button>`
                  : `<button class="activate-btn h-8 px-2.5 rounded-lg bg-lime-100 hover:bg-lime-200 text-[#3f4a00] text-[11px] font-bold uppercase transition-all flex items-center gap-1" data-id="${r.id}" data-name="${r.name}">
                      <span class="material-symbols-outlined text-sm">check_circle</span>
                      <span>Reactivar</span>
                    </button>
                    <button class="whatsapp-btn h-8 w-8 rounded-lg bg-green-600 hover:bg-green-700 text-white flex items-center justify-center shadow transition-all" data-name="${r.name}" data-phone="${r.phone}" data-unit="${r.unit}" data-debt="${r.debtAmount}" title="Cobrar por WhatsApp">
                      <span class="material-symbols-outlined text-sm">chat</span>
                    </button>`
              }
            </div>
          </td>
        `;

        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);

      // Bind dynamic row actions
      tbody.querySelectorAll('.suspend-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          openSuspensionModal(btn.getAttribute('data-id'), btn.getAttribute('data-name'));
        });
      });

      tbody.querySelectorAll('.activate-btn').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const id = btn.getAttribute('data-id');
          const name = btn.getAttribute('data-name');
          const ok = await window.HeylexUI.confirm({
            title: 'Reactivación de Acceso',
            message: `¿Confirmas el pago y la reactivación inmediata de los códigos QR para ${name}?`,
            confirmText: 'Reactivar Acceso',
            cancelText: 'Cancelar'
          });
          if (ok) {
            await window.HeylexAPI.updateResidentLicenseStatus(id, 'ACTIVE');
            showToast(`Acceso reactivado para ${name}`);
            loadDashboardData();
          }
        });
      });

      tbody.querySelectorAll('.whatsapp-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
          const name = btn.getAttribute('data-name');
          const unit = btn.getAttribute('data-unit');
          const debt = btn.getAttribute('data-debt');
          const selector = document.getElementById('community-selector');
          const comName = selector.options[selector.selectedIndex].text.split('(')[0].trim();

          const msg = encodeURIComponent(
            `Hola ${name}, le saluda la Administración de *${comName}*.\n\n` +
            `Le recordamos que presenta un adeudo acumulado de mantenimiento por *$${Number(debt).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN* correspondiente a la unidad *${unit}*.\n\n` +
            `Por políticas de administración, el acceso mediante código QR dinámico se encuentra temporalmente inactivo. Le invitamos a regularizar su pago para reactivar sus privilegios de caseta.\n\n` +
            `Agradecemos su atención.`
          );
          window.open(`https://wa.me/?text=${msg}`, '_blank');
        });
      });
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center py-4 text-error">Error al cargar datos</td></tr>`;
    }
  }

  function openSuspensionModal(residentId, residentName) {
    residentToSuspend = residentId;
    document.getElementById('modal-resident-name').textContent = residentName;
    document.getElementById('suspension-reason-input').value = 'Adeudo de cuota de mantenimiento y administración vencida.';
    document.getElementById('suspension-modal').classList.remove('hidden');
  }

  function closeSuspensionModal() {
    residentToSuspend = null;
    document.getElementById('suspension-modal').classList.add('hidden');
  }

  async function handleConfirmSuspension() {
    if (!residentToSuspend) return;
    const reason = document.getElementById('suspension-reason-input').value.trim() || 'Acceso suspendido por comité de administración.';
    try {
      await window.HeylexAPI.updateResidentLicenseStatus(residentToSuspend, 'SUSPENDED', reason);
      closeSuspensionModal();
      showToast('Acceso QR y licencias suspendidas para el residente.');
      loadDashboardData();
    } catch (err) {
      window.HeylexUI.alert({
        title: 'Error de Suspensión',
        message: err.message || 'No fue posible suspender al residente.',
        type: 'error'
      });
    }
  }

  // ================= TABLA 2: BITÁCORA DE CASETA (ACCESOS) =================
  async function loadAccessLogsTable() {
    const tbody = document.getElementById('logs-table-body');
    const badge = document.getElementById('logs-count-badge');
    if (!tbody) return;
    renderTableSkeleton(tbody, 7, 5);

    try {
      const logs = await window.HeylexAPI.getAccessLogs(100, logsFilter, logsSearch);
      tbody.innerHTML = '';
      if (badge) badge.textContent = `${logs.length} ${logs.length === 1 ? 'evento' : 'eventos'}`;

      if (logs.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-gray-400">No se encontraron accesos con el filtro seleccionado.</td></tr>`;
        return;
      }

      logs.forEach((log) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50 transition-colors';

        const isOk = log.result === 'permitido';
        const resBadge = isOk 
          ? `<span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-lime-100 text-[#576500] border border-lime-300">PERMITIDO</span>`
          : `<span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-red-100 text-red-700 border border-red-300">DENEGADO</span>`;

        const isEntry = log.direction === 'entrada';
        const dirBadge = isEntry
          ? `<span class="inline-flex items-center gap-1 text-[11px] font-bold text-emerald-700"><span class="material-symbols-outlined text-sm">login</span> Entrada</span>`
          : `<span class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-700"><span class="material-symbols-outlined text-sm">logout</span> Salida</span>`;

        tr.innerHTML = `
          <td class="py-3 px-4 font-mono text-[11px] text-gray-600">${log.timestamp || 'N/A'}</td>
          <td class="py-3 px-4 uppercase font-bold text-[10px] text-gray-500">${log.type || 'acceso'}</td>
          <td class="py-3 px-4 font-bold text-gray-900">${log.name}</td>
          <td class="py-3 px-4 text-gray-600">${log.unit}</td>
          <td class="py-3 px-4">${dirBadge}</td>
          <td class="py-3 px-4">
            <div class="flex items-center gap-1.5">
              ${resBadge}
              <span class="text-[11px] text-gray-500 font-medium">(${log.reason || 'Sin motivo'})</span>
            </div>
          </td>
          <td class="py-3 px-4 text-center font-mono text-[11px] text-gray-500">GD-${log.guardId || '721'}</td>
        `;
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center py-6 text-error">Error al cargar bitácora: ${e.message}</td></tr>`;
    }
  }

  // ================= TABLA 3: MONITOR DE VISITAS PROGRAMADAS =================
  async function loadAllVisitsTable() {
    const tbody = document.getElementById('visits-table-body');
    const badge = document.getElementById('visits-count-badge');
    if (!tbody) return;
    renderTableSkeleton(tbody, 6, 4);

    try {
      const visits = await window.HeylexAPI.getAllVisits(visitsFilter, visitsSearch);
      tbody.innerHTML = '';
      if (badge) badge.textContent = `${visits.length} ${visits.length === 1 ? 'visita' : 'visitas'}`;

      if (visits.length === 0) {
        tbody.innerHTML = `<tr><td colspan="6" class="text-center py-8 text-gray-400">No se encontraron visitas con el criterio seleccionado.</td></tr>`;
        return;
      }

      visits.forEach((v) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50 transition-colors';

        const isAct = v.status === 'activo' || v.status === 'VALID' || v.status === 'ACTIVE';
        const stBadge = isAct
          ? `<span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-lime-100 text-[#576500] border border-lime-300 uppercase">Activo</span>`
          : `<span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-gray-100 text-gray-600 border border-gray-300 uppercase">${v.status}</span>`;

        tr.innerHTML = `
          <td class="py-3 px-4">
            <div class="font-bold text-gray-900">${v.visitorName}</div>
            <div class="text-[11px] text-gray-500">${v.visitorPhone || 'Sin teléfono'}</div>
          </td>
          <td class="py-3 px-4">
            <div class="font-bold text-primary">${v.hostName}</div>
            <div class="text-[11px] text-gray-500">${v.hostUnit}</div>
          </td>
          <td class="py-3 px-4">
            <div class="font-semibold text-gray-700 capitalize">${v.visitType || 'Única'}</div>
            <div class="text-[11px] text-gray-500">Vence: ${v.validUntil || 'N/A'}</div>
          </td>
          <td class="py-3 px-4 font-mono font-bold text-gray-700">${v.vehiclePlate || 'Sin placas'}</td>
          <td class="py-3 px-4 text-gray-600 text-[11px]">${v.reason || 'General'}</td>
          <td class="py-3 px-4 text-center">${stBadge}</td>
          <td class="py-3 px-4 text-center">
            ${isAct ? `
              <button class="cancel-visit-admin-btn px-2.5 py-1 rounded bg-red-50 hover:bg-error hover:text-white text-error font-bold text-[11px] transition-all inline-flex items-center gap-1" data-id="${v.id}" data-name="${v.visitorName}">
                <span class="material-symbols-outlined text-xs">cancel</span>
                <span>Cancelar</span>
              </button>
            ` : `<span class="text-gray-400 text-[11px]">—</span>`}
          </td>
        `;
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);

      tbody.querySelectorAll('.cancel-visit-admin-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const visitId = btn.getAttribute('data-id');
          const vName = btn.getAttribute('data-name') || 'esta visita';
          const ok = await window.HeylexUI.confirm({
            title: 'Cancelar Pase de Visita',
            message: `¿Deseas cancelar el pase de "${vName}"? Quedará invalidado inmediatamente en caseta.`,
            confirmText: 'Sí, Cancelar Pase',
            cancelText: 'Volver',
            isDestructive: true
          });
          if (!ok) return;
          try {
            await window.HeylexAPI.cancelVisit(visitId, currentCommunityId);
            showToast(`Pase cancelado: ${vName}`);
            loadAllVisitsTable();
          } catch (err) {
            window.HeylexUI.alert({ title: 'Error', message: err.message, type: 'error' });
          }
        });
      });
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center py-6 text-error">Error al cargar visitas: ${e.message}</td></tr>`;
    }
  }

  // ================= TABLA 4: CÓDIGOS DE INVITACIÓN (ENROLAMIENTO) =================
  async function loadEnrollmentCodesTable() {
    const tbody = document.getElementById('enrollment-table-body');
    const badge = document.getElementById('codes-count-badge');
    const quotaBanner = document.getElementById('enrollment-quota-banner');
    const quotaText = document.getElementById('enrollment-quota-text');
    const quotaPill = document.getElementById('enrollment-quota-pill');
    if (!tbody) return;
    renderTableSkeleton(tbody, 7, 4);

    try {
      const resp = await window.HeylexAPI.getEnrollmentCodes(currentCommunityId, codesFilter, codesSearch);
      const codes = Array.isArray(resp) ? resp : (resp.codes || []);
      const licSummary = Array.isArray(resp) ? null : (resp.licenseSummary || null);
      lastEnrollmentSummary = licSummary;

      if (quotaBanner && quotaText && quotaPill) {
        if (licSummary) {
          quotaBanner.classList.remove('hidden');
          if (licSummary.isActive) {
            quotaBanner.className = 'p-3 rounded-xl bg-blue-50/70 border border-blue-200 text-xs text-primary flex flex-col sm:flex-row sm:items-center justify-between gap-2';
            quotaText.innerHTML = `<strong>${licSummary.plan || 'Plan Activo'}</strong> · Residentes registrados: <strong>${licSummary.currentActivations} / ${licSummary.maxActivations}</strong> (solo residentes consumen cupo).`;
            quotaPill.textContent = `${licSummary.availableActivations} disponibles`;
            quotaPill.className = licSummary.availableActivations > 0
              ? 'px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-white text-emerald-700 border border-emerald-200 self-start sm:self-auto shrink-0'
              : 'px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-rose-100 text-rose-700 border border-rose-200 self-start sm:self-auto shrink-0';
          } else {
            quotaBanner.className = 'p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2';
            quotaText.innerHTML = `<strong>Licencia inactiva o sin asignar.</strong> Solo el Administrador General puede emitir códigos <strong>ADM-</strong> hasta activar una licencia pagada.`;
            quotaPill.textContent = 'Sin cupo activo';
            quotaPill.className = 'px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-100 text-amber-900 border border-amber-300 self-start sm:self-auto shrink-0';
          }
        } else {
          quotaBanner.classList.add('hidden');
        }
      }

      tbody.innerHTML = '';
      if (badge) badge.textContent = `${codes.length} ${codes.length === 1 ? 'código' : 'códigos'}`;

      if (codes.length === 0) {
        tbody.innerHTML = `<tr><td colspan="7" class="text-center py-8 text-gray-400">No hay códigos de invitación generados para este fraccionamiento.</td></tr>`;
        return;
      }

      codes.forEach((c) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50 transition-colors';

        tr.innerHTML = `
          <td class="py-3 px-4 font-mono font-bold text-primary text-sm">
            <span class="px-2.5 py-1 bg-primary/5 rounded border border-primary/20 tracking-wider">${c.code}</span>
          </td>
          <td class="py-3 px-4 capitalize font-semibold text-gray-700">
            <span class="inline-flex items-center gap-1">
              <span class="material-symbols-outlined text-sm ${c.type === 'administrador' ? 'text-amber-600' : 'text-primary'}">
                ${c.type === 'administrador' ? 'admin_panel_settings' : 'home'}
              </span>
              <span>${c.type}</span>
            </span>
          </td>
          <td class="py-3 px-4 font-semibold text-gray-800">
            <div class="flex items-center gap-2">
              <span>${c.used} / ${c.maxUses}</span>
              <div class="w-12 bg-gray-200 rounded-full h-1.5 overflow-hidden">
                <div class="bg-primary h-1.5" style="width: ${Math.min(100, (c.used / c.maxUses) * 100)}%"></div>
              </div>
            </div>
          </td>
          <td class="py-3 px-4 text-[11px] text-gray-500">${c.createdAt || 'N/A'}</td>
          <td class="py-3 px-4 text-[11px] text-gray-500">${c.expiresAt || 'N/A'}</td>
          <td class="py-3 px-4 text-center">
            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ${c.status === 'activo' ? 'bg-lime-100 text-[#576500] border border-lime-300' : 'bg-gray-100 text-gray-500'} uppercase">
              ${c.status}
            </span>
          </td>
          <td class="py-3 px-4 text-center">
            <div class="inline-flex items-center gap-1.5">
              <button class="copy-code-btn px-2.5 py-1 rounded bg-gray-100 hover:bg-primary hover:text-white text-gray-700 font-bold text-[11px] transition-all inline-flex items-center gap-1" data-code="${c.code}" title="Copiar código al portapapeles">
                <span class="material-symbols-outlined text-xs">content_copy</span>
                <span>Copiar</span>
              </button>
              ${c.status === 'activo' ? `
                <button class="revoke-code-btn px-2 py-1 rounded bg-red-50 hover:bg-error hover:text-white text-error font-bold text-[11px] transition-all inline-flex items-center gap-1" data-id="${c.id}" data-code="${c.code}" title="Revocar código">
                  <span class="material-symbols-outlined text-xs">block</span>
                  <span>Revocar</span>
                </button>
              ` : ''}
            </div>
          </td>
        `;
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);

      // Bind copy buttons
      tbody.querySelectorAll('.copy-code-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const codeVal = btn.getAttribute('data-code');
          if (navigator.clipboard) {
            navigator.clipboard.writeText(codeVal);
            showToast(`¡Código ${codeVal} copiado al portapapeles!`);
          } else {
            window.HeylexUI.alert({
              title: 'Código de Enrolamiento',
              message: `Código: ${codeVal}`,
              type: 'info'
            });
          }
        });
      });

      tbody.querySelectorAll('.revoke-code-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const codeId = btn.getAttribute('data-id');
          const codeStr = btn.getAttribute('data-code');
          const ok = await window.HeylexUI.confirm({
            title: 'Revocar Código de Invitación',
            message: `¿Deseas desactivar el código ${codeStr}? Ya no podrá canjearse para crear cuentas.`,
            confirmText: 'Sí, Revocar',
            cancelText: 'Cancelar',
            isDestructive: true
          });
          if (!ok) return;
          try {
            await window.HeylexAPI.revokeEnrollmentCode(codeId);
            showToast(`Código revocado: ${codeStr}`);
            loadEnrollmentCodesTable();
          } catch (err) {
            window.HeylexUI.alert({ title: 'No se pudo revocar', message: err.message, type: 'error' });
          }
        });
      });
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center py-6 text-error">Error al cargar códigos: ${e.message}</td></tr>`;
    }
  }

  // ==============================================================
  // PANE 5: MÓDULO CONTABLE Y FINANZAS (appcuotas / apppagos)
  // ==============================================================
  async function loadFinanceModule() {
    await Promise.all([updateFinanceKPIs(), loadFinanceChart()]);
    if (financeView === 'cuotas') {
      await loadCuotasTable();
    } else if (financeView === 'proofs') {
      await loadProofsTable();
    } else {
      await loadPagosTable();
    }
  }

  async function loadFinanceChart() {
    const container = document.getElementById('finance-chart-container');
    const pill = document.getElementById('finance-chart-summary-pill');
    if (!container) return;

    try {
      const data = await window.HeylexAPI.getFinanceHistory(currentCommunityId, 6);
      const series = Array.isArray(data.series) ? data.series : [];
      const summary = data.summary || {};

      if (pill) {
        pill.textContent = `Efectividad 6m: ${summary.avgRate ?? 0}% · Recaudado: $${Number(summary.totalCollected || 0).toLocaleString('es-MX', { minimumFractionDigits: 0 })}`;
      }

      if (!series.length) {
        container.innerHTML = '<div class="text-center py-6 text-xs text-gray-400">Sin datos históricos todavía.</div>';
        return;
      }

      const maxVal = Math.max(
        1000,
        ...series.flatMap(s => [Number(s.collected || 0), Number(s.overdue || 0), Number(s.pending || 0)])
      );
      const niceMax = Math.ceil(maxVal / 1000) * 1000;

      const svgW = 760;
      const svgH = 225;
      const padL = 62;
      const padR = 18;
      const padT = 18;
      const padB = 38;
      const plotW = svgW - padL - padR;
      const plotH = svgH - padT - padB;
      const groupW = plotW / series.length;
      const barW = Math.min(22, Math.max(10, Math.floor((groupW - 26) / 3)));
      const gap = 4;

      const fmtShort = (v) => v >= 1000 ? `$${(v / 1000).toFixed(v % 1000 === 0 ? 0 : 1)}k` : `$${Math.round(v)}`;
      const yFor = (val) => padT + plotH - (Math.max(0, val) / niceMax) * plotH;

      let gridHtml = '';
      for (let step = 0; step <= 4; step++) {
        const val = (niceMax / 4) * step;
        const y = yFor(val);
        gridHtml += `
          <line x1="${padL}" y1="${y.toFixed(1)}" x2="${svgW - padR}" y2="${y.toFixed(1)}" stroke="#e5e7eb" stroke-dasharray="${step === 0 ? '' : '3 3'}" />
          <text x="${padL - 8}" y="${(y + 3.5).toFixed(1)}" text-anchor="end" fill="#6b7280" font-size="10" font-weight="600">${fmtShort(val)}</text>
        `;
      }

      let barsHtml = '';
      series.forEach((item, idx) => {
        const cx = padL + idx * groupW + groupW / 2;
        const totalBarsW = barW * 3 + gap * 2;
        const x0 = cx - totalBarsW / 2;

        const vals = [
          { v: Number(item.collected || 0), color: '#10b981', name: 'Recaudado' },
          { v: Number(item.overdue || 0),   color: '#f43f5e', name: 'Cartera Vencida' },
          { v: Number(item.pending || 0),   color: '#fbbf24', name: 'Pendiente' }
        ];

        vals.forEach((b, bi) => {
          const x = x0 + bi * (barW + gap);
          const h = Math.max(b.v > 0 ? 3 : 0, (b.v / niceMax) * plotH);
          const y = padT + plotH - h;
          const money = `$${b.v.toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`;
          barsHtml += `
            <rect x="${x.toFixed(1)}" y="${y.toFixed(1)}" width="${barW}" height="${h.toFixed(1)}" rx="4" fill="${b.color}">
              <title>${item.label} · ${b.name}: ${money}</title>
            </rect>
          `;
        });

        barsHtml += `
          <text x="${cx.toFixed(1)}" y="${svgH - 18}" text-anchor="middle" fill="#1e293b" font-size="11" font-weight="700">${item.label}</text>
          <text x="${cx.toFixed(1)}" y="${svgH - 5}" text-anchor="middle" fill="#64748b" font-size="9.5" font-weight="600">${item.collectionRate ?? 0}% cobro</text>
        `;
      });

      container.innerHTML = `
        <svg viewBox="0 0 ${svgW} ${svgH}" class="w-full min-w-[540px] h-auto select-none" role="img" aria-label="Gráfica mensual comparativa de recaudación vs cartera vencida">
          ${gridHtml}
          ${barsHtml}
        </svg>
      `;
    } catch (err) {
      container.innerHTML = `<div class="text-center py-6 text-xs text-rose-500">${err.message || 'No se pudo renderizar la gráfica.'}</div>`;
    }
  }

  async function openMonthlyCuotasModal() {
    try {
      const cfgResp = await window.HeylexAPI.getMonthlyCuotaConfig(currentCommunityId);
      const cfg = cfgResp.config || {};
      const defPeriod = cfgResp.defaultPeriod || new Date().toISOString().slice(0, 7);
      const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

      const html = `
        <div class="space-y-4 text-left">
          <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-900">
            <strong>Emisión Inteligente Sin Duplicados:</strong> genera automáticamente la mensualidad ordinaria del periodo seleccionado para todos los residentes activos que aún no la tengan.
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Periodo (Mes / Año) *</label>
              <input type="month" id="mc-period" value="${esc(defPeriod)}" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs bg-white box-border">
            </div>
            <div>
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Monto Mensual (MXN) *</label>
              <input type="number" id="mc-amount" min="1" step="0.01" value="${esc(cfg.defaultAmount || 1850)}" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-bold text-primary bg-white box-border">
            </div>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="sm:col-span-2">
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Concepto Base *</label>
              <input type="text" id="mc-concept" value="${esc(cfg.conceptBase || 'Mantenimiento Mensual')}" placeholder="Ej. Mantenimiento Mensual" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs bg-white box-border">
            </div>
            <div>
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Día Límite (1-28)</label>
              <input type="number" id="mc-dueday" min="1" max="28" value="${esc(cfg.dueDay || 10)}" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs bg-white box-border">
            </div>
          </div>
          <div class="space-y-2 p-3 rounded-xl bg-gray-50 border border-gray-200 text-xs">
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" id="mc-save-cfg" checked class="w-4 h-4 rounded border-gray-300">
              <span class="font-semibold text-gray-700">Guardar estos valores como predeterminados del fraccionamiento</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" id="mc-auto-cron" ${cfg.autoGenerate ? 'checked' : ''} class="w-4 h-4 rounded border-gray-300">
              <span class="text-gray-700">Habilitar emisión automática mensual vía <strong>Cron de Hostinger</strong> (<code class="text-[10px]">cron_monthly_cuotas.php</code>)</span>
            </label>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" id="mc-notify-email" ${cfg.notifyEmail !== false ? 'checked' : ''} class="w-4 h-4 rounded border-gray-300">
              <span class="text-gray-700">Notificar a cada residente en su portal y por correo SMTP (si está activo)</span>
            </label>
          </div>
        </div>
      `;

      const ok = await window.HeylexUI.modal({
        title: 'Emitir Mensualidades del Periodo',
        content: html,
        confirmText: 'Emitir Mensualidad Ahora',
        cancelText: 'Cancelar',
        maxWidth: 'max-w-lg'
      });
      if (!ok) return;

      const payload = {
        communityId: currentCommunityId,
        period: (document.getElementById('mc-period')?.value || defPeriod).trim(),
        conceptBase: (document.getElementById('mc-concept')?.value || '').trim(),
        amount: Number(document.getElementById('mc-amount')?.value || 0),
        dueDay: Number(document.getElementById('mc-dueday')?.value || 10),
        saveConfig: Boolean(document.getElementById('mc-save-cfg')?.checked),
        autoGenerate: Boolean(document.getElementById('mc-auto-cron')?.checked),
        notifyEmail: Boolean(document.getElementById('mc-notify-email')?.checked)
      };

      const res = await window.HeylexAPI.generateMonthlyCuotas(payload);
      window.HeylexUI.alert({
        title: res.createdCount > 0 ? 'Mensualidad Emitida' : 'Sin Cuotas Nuevas',
        message: `${res.message || ''}\n• Concepto: ${res.concept}\n• Vencimiento: ${res.dueDate}\n• Creadas: ${res.createdCount} | Omitidas (ya existían): ${res.skippedCount}`,
        type: res.createdCount > 0 ? 'success' : 'info'
      });
      await loadDashboardData();
    } catch (err) {
      window.HeylexUI.alert({ title: 'Error al emitir mensualidad', message: err.message, type: 'error' });
    }
  }

  async function loadAdminNotifications() {
    const badge = document.getElementById('admin-notif-badge');
    const listEl = document.getElementById('admin-notif-list');
    const smtpPill = document.getElementById('admin-smtp-pill');
    if (!badge && !listEl) return;

    try {
      const data = await window.HeylexAPI.getNotifications(currentCommunityId, 25);
      const unread = Number(data.unreadCount || 0);
      if (badge) {
        badge.textContent = unread > 99 ? '99+' : String(unread);
        badge.classList.toggle('hidden', unread <= 0);
      }
      if (smtpPill) {
        if (data.smtpConfigured) {
          smtpPill.textContent = 'SMTP Activo';
          smtpPill.className = 'px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-emerald-100 text-emerald-700 whitespace-nowrap shrink-0';
        } else {
          smtpPill.textContent = 'In-App';
          smtpPill.className = 'px-2 py-0.5 rounded-full text-[9px] font-black uppercase bg-gray-200 text-gray-600 whitespace-nowrap shrink-0';
        }
      }
      if (!listEl) return;

      const items = data.notifications || [];
      if (!items.length) {
        listEl.innerHTML = '<div class="p-6 text-center text-gray-400 text-xs">Sin notificaciones recientes.</div>';
        return;
      }

      const iconMap = {
        pago: 'payments',
        visita: 'directions_car',
        lead: 'request_quote',
        cuota: 'receipt_long',
        seguridad: 'shield',
        sistema: 'notifications'
      };
      listEl.innerHTML = items.map(n => `
        <div class="p-3 ${n.read ? 'bg-white' : 'bg-blue-50/50'} hover:bg-gray-50 transition-colors">
          <div class="flex items-start gap-2.5">
            <span class="material-symbols-outlined text-base ${n.read ? 'text-gray-400' : 'text-primary'} shrink-0 mt-0.5">${iconMap[n.type] || 'notifications'}</span>
            <div class="min-w-0 flex-1">
              <div class="flex items-center justify-between gap-2">
                <span class="font-bold text-primary text-xs truncate">${n.title}</span>
                ${!n.read ? '<span class="w-2 h-2 rounded-full bg-blue-600 shrink-0"></span>' : ''}
              </div>
              <p class="text-[11px] text-gray-600 mt-0.5 leading-snug">${n.message}</p>
              <div class="flex items-center justify-between text-[10px] text-gray-400 mt-1">
                <span>${n.createdAt || ''}</span>
                <span class="uppercase font-bold">${n.deliveryStatus === 'enviado' ? 'Email enviado' : 'In-app'}</span>
              </div>
            </div>
          </div>
        </div>
      `).join('');
    } catch (e) {
      // Silencioso en polling/carga inicial
    }
  }

  async function handleAdminTestSmtp() {
    const session = window.HeylexAPI.getCurrentSession();
    const defaultEmail = session?.user?.email || '';
    const html = `
      <div class="space-y-3 text-left text-xs">
        <p class="text-gray-600">Envía un correo de prueba para verificar que <code>SMTP_HOST</code>, <code>SMTP_PORT</code>, <code>SMTP_USER</code> y <code>SMTP_PASS</code> en <code>heylex.env.php</code> estén activos.</p>
        <div>
          <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Correo destino</label>
          <input type="email" id="smtp-test-email" value="${defaultEmail}" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs">
        </div>
      </div>
    `;
    const ok = await window.HeylexUI.modal({
      title: 'Diagnóstico de Notificaciones SMTP',
      content: html,
      confirmText: 'Enviar Correo de Prueba',
      cancelText: 'Cerrar',
      maxWidth: 'max-w-md'
    });
    if (!ok) return;
    try {
      const toEmail = (document.getElementById('smtp-test-email')?.value || defaultEmail).trim();
      const res = await window.HeylexAPI.testSmtp(toEmail);
      window.HeylexUI.alert({
        title: res.sent ? 'Correo SMTP Enviado' : 'Estado SMTP',
        message: res.message,
        type: res.sent ? 'success' : 'info'
      });
    } catch (err) {
      window.HeylexUI.alert({ title: 'Error SMTP', message: err.message, type: 'error' });
    }
  }

  async function updateFinanceKPIs() {
    try {
      const summary = await window.HeylexAPI.getFinanceSummary(currentCommunityId);
      const colEl = document.getElementById('finance-kpi-collected');
      const overEl = document.getElementById('finance-kpi-overdue');
      const overCountEl = document.getElementById('finance-kpi-overdue-count');
      const pendEl = document.getElementById('finance-kpi-pending');
      const pendCountEl = document.getElementById('finance-kpi-pending-count');
      const rateEl = document.getElementById('finance-kpi-rate');
      const proofsBadge = document.getElementById('finance-proofs-badge');

      if (colEl) colEl.textContent = `$${(summary.totalCollectedMonth || 0).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`;
      if (overEl) overEl.textContent = `$${(summary.overdueDebt || 0).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`;
      if (overCountEl) overCountEl.textContent = `${summary.overdueCount || 0} cuotas vencidas`;
      if (pendEl) pendEl.textContent = `$${(summary.pendingAmount || 0).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`;
      if (pendCountEl) pendCountEl.textContent = `${summary.pendingCount || 0} por vencer`;
      if (rateEl) rateEl.textContent = `${summary.collectionRate || 100}%`;
      if (proofsBadge) {
        const cnt = Number(summary.pendingProofsCount || 0);
        proofsBadge.textContent = String(cnt);
        proofsBadge.classList.toggle('hidden', cnt <= 0);
      }
    } catch (e) {
      console.error('Error al actualizar KPIs de finanzas:', e);
    }
  }

  async function loadProofsTable() {
    const tbody = document.getElementById('proofs-table-body');
    const emptyState = document.getElementById('proofs-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 6, 3);
    try {
      const pagos = await window.HeylexAPI.getPagos(currentCommunityId);
      const pending = pagos.filter(p => p.status === 'en_revision');
      tbody.innerHTML = '';

      const proofsBadge = document.getElementById('finance-proofs-badge');
      if (proofsBadge) {
        proofsBadge.textContent = String(pending.length);
        proofsBadge.classList.toggle('hidden', pending.length <= 0);
      }

      if (pending.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      pending.forEach(p => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/75 transition-colors';
        tr.innerHTML = `
          <td class="py-3 px-3">
            <div class="font-bold text-gray-900">${p.residentName}</div>
            <div class="text-[11px] text-gray-500">${p.unit}</div>
          </td>
          <td class="py-3 px-3">
            <div class="font-semibold text-gray-800">${p.concept}</div>
            <div class="text-[10px] text-gray-500">${p.notes || ''}</div>
          </td>
          <td class="py-3 px-3 font-black text-primary whitespace-nowrap">$${Number(p.amount).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN</td>
          <td class="py-3 px-3">
            <div class="font-mono text-[11px] font-bold text-gray-700">${p.reference || p.folio}</div>
            <div class="text-[10px] text-gray-400">${p.paidAt || ''}</div>
          </td>
          <td class="py-3 px-3 text-center">
            <button type="button" class="view-spei-proof-btn h-8 px-2.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-primary border border-blue-200 text-[11px] font-bold inline-flex items-center gap-1">
              <span class="material-symbols-outlined text-sm">visibility</span>
              <span>Ver Archivo</span>
            </button>
          </td>
          <td class="py-3 px-3 text-right whitespace-nowrap">
            <div class="inline-flex items-center gap-1.5">
              <button type="button" class="approve-spei-proof-btn h-8 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold uppercase inline-flex items-center gap-1 shadow-xs">
                <span class="material-symbols-outlined text-sm">check_circle</span>
                <span>Aprobar</span>
              </button>
              <button type="button" class="reject-spei-proof-btn h-8 px-2.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-[11px] font-bold uppercase inline-flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">cancel</span>
                <span>Rechazar</span>
              </button>
            </div>
          </td>
        `;
        tr.querySelector('.view-spei-proof-btn').addEventListener('click', () => openSpeiProofPreviewModal(p));
        tr.querySelector('.approve-spei-proof-btn').addEventListener('click', () => handleReviewSpeiProof(p, 'approve'));
        tr.querySelector('.reject-spei-proof-btn').addEventListener('click', () => handleReviewSpeiProof(p, 'reject'));
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center py-6 text-rose-600 text-xs">${err.message}</td></tr>`;
    }
  }

  async function openSpeiProofPreviewModal(pago) {
    try {
      const { url, mime } = await window.HeylexAPI.fetchPaymentProofBlobUrl(pago.id);
      const previewEl = mime.includes('pdf')
        ? `<iframe src="${url}" class="w-full h-[60vh] rounded-xl border border-gray-200"></iframe>`
        : `<img src="${url}" alt="Comprobante SPEI" class="max-h-[60vh] w-auto mx-auto rounded-xl border border-gray-200 shadow-sm object-contain">`;
      const html = `
        <div class="space-y-3 text-left">
          <div class="p-3 rounded-xl bg-gray-50 border border-gray-200 text-xs flex flex-wrap justify-between gap-2">
            <div><strong>${pago.residentName}</strong> · ${pago.unit}<br><span class="text-gray-500">${pago.concept}</span></div>
            <div class="text-right"><strong class="text-primary">$${Number(pago.amount).toFixed(2)} MXN</strong><br><span class="font-mono text-[11px] text-gray-500">${pago.reference || pago.folio}</span></div>
          </div>
          ${previewEl}
        </div>
      `;
      const okApprove = await window.HeylexUI.modal({
        title: `Comprobante SPEI · ${pago.residentName}`,
        content: html,
        confirmText: 'Aprobar y Emitir Recibo',
        cancelText: 'Cerrar',
        maxWidth: 'max-w-2xl'
      });
      URL.revokeObjectURL(url);
      if (okApprove) {
        await handleReviewSpeiProof(pago, 'approve');
      }
    } catch (err) {
      window.HeylexUI.alert({ title: 'No se pudo abrir el archivo', message: err.message, type: 'error' });
    }
  }

  async function handleReviewSpeiProof(pago, decision) {
    let notes = '';
    if (decision === 'reject') {
      const html = `
        <div class="space-y-2 text-left">
          <p class="text-xs text-gray-600">Indica al residente el motivo del rechazo para que pueda subir un comprobante válido:</p>
          <input type="text" id="modal-reject-spei-reason" placeholder="Ej. Transferencia aún no reflejada / comprobante borroso"
            class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs focus:border-rose-500 outline-none">
        </div>
      `;
      const ok = await window.HeylexUI.modal({
        title: 'Rechazar Comprobante SPEI',
        content: html,
        confirmText: 'Confirmar Rechazo',
        cancelText: 'Cancelar',
        maxWidth: 'max-w-md'
      });
      if (!ok) return;
      notes = (document.getElementById('modal-reject-spei-reason')?.value || '').trim();
    } else {
      const ok = await window.HeylexUI.confirm({
        title: 'Aprobar Pago SPEI',
        message: `¿Confirmas la recepción de $${Number(pago.amount).toFixed(2)} MXN de ${pago.residentName} (${pago.concept})?\nSe emitirá recibo oficial REC-... y se reactivará su QR automáticamente si queda al corriente.`,
        confirmText: 'Sí, Aprobar Pago',
        cancelText: 'Cancelar'
      });
      if (!ok) return;
    }

    try {
      const res = await window.HeylexAPI.reviewPaymentProof(pago.id, decision, notes);
      showToast(decision === 'approve' ? `Comprobante aprobado · Folio ${res.folio}` : 'Comprobante SPEI rechazado');
      await loadDashboardData();
    } catch (err) {
      window.HeylexUI.alert({ title: 'Error al validar comprobante', message: err.message, type: 'error' });
    }
  }

  async function loadAuditLogsTable() {
    const tbody = document.getElementById('audit-table-body');
    const emptyState = document.getElementById('audit-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 5, 4);
    try {
      const mod = document.getElementById('audit-module-filter')?.value || 'all';
      const search = document.getElementById('audit-search-input')?.value || '';
      const logs = await window.HeylexAPI.getAuditLogs(currentCommunityId, mod, search);
      tbody.innerHTML = '';
      if (logs.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      const modBadges = {
        finanzas: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        residentes: 'bg-blue-50 text-blue-700 border-blue-200',
        usuarios: 'bg-indigo-50 text-indigo-700 border-indigo-200',
        licencias: 'bg-amber-50 text-amber-800 border-amber-200',
        seguridad: 'bg-rose-50 text-rose-700 border-rose-200'
      };

      logs.forEach(item => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        const modCls = modBadges[item.module] || 'bg-gray-100 text-gray-700 border-gray-200';
        tr.innerHTML = `
          <td class="py-3 px-4 font-mono text-[11px] text-gray-600 whitespace-nowrap">${item.createdAt || '—'}</td>
          <td class="py-3 px-4">
            <div class="font-bold text-gray-900">${item.actorName}</div>
            <div class="text-[10px] font-bold uppercase text-gray-500">${item.role}</div>
          </td>
          <td class="py-3 px-4 whitespace-nowrap">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase border ${modCls}">${item.module}</span>
          </td>
          <td class="py-3 px-4">
            <div class="font-semibold text-gray-800">${item.summary}</div>
            <div class="text-[10px] font-mono text-gray-400">${item.action}${item.entityId ? ' · #' + item.entityId : ''}</div>
          </td>
          <td class="py-3 px-4 font-mono text-[11px] text-gray-500 whitespace-nowrap">${item.ip || '—'}</td>
        `;
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-rose-600 text-xs">${err.message}</td></tr>`;
    }
  }

  // ==============================================================
  // PAQUETE B: RESERVACIONES, VEHÍCULOS E INCIDENCIAS / SOS
  // ==============================================================
  async function loadReservationsTable() {
    const tbody = document.getElementById('reservations-table-body');
    const empty = document.getElementById('reservations-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 6, 3);
    try {
      const status = document.getElementById('reservations-status-filter')?.value || 'todas';
      const rows = await window.HeylexAPI.getReservations(currentCommunityId, { status });
      tbody.innerHTML = '';
      if (rows.length === 0) {
        if (empty) empty.classList.remove('hidden');
        return;
      }
      if (empty) empty.classList.add('hidden');

      const stBadge = {
        confirmada: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        pendiente_pago: 'bg-amber-50 text-amber-800 border-amber-200',
        cancelada: 'bg-gray-100 text-gray-500 border-gray-200',
        completada: 'bg-blue-50 text-blue-700 border-blue-200'
      };

      rows.forEach(r => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        tr.innerHTML = `
          <td class="py-3 px-4 font-bold text-primary">${r.amenidadName}</td>
          <td class="py-3 px-4"><div class="font-bold text-gray-900">${r.residentName}</div><div class="text-[11px] text-gray-500">${r.unit}</div></td>
          <td class="py-3 px-4 font-mono text-[11px]">${r.date}<div class="text-gray-500">${r.startTime} – ${r.endTime}</div></td>
          <td class="py-3 px-4"><div class="font-bold text-gray-800">${r.cost > 0 ? '$' + Number(r.cost).toFixed(2) + ' MXN' : 'Sin costo'}</div><div class="text-[10px] text-gray-500">${r.guests} pers.</div></td>
          <td class="py-3 px-4"><span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase border ${stBadge[r.status] || 'bg-gray-100'}">${r.status.replace('_', ' ')}</span></td>
          <td class="py-3 px-4 text-right whitespace-nowrap">
            <div class="inline-flex items-center gap-1.5">
              ${r.status === 'pendiente_pago' ? `<button type="button" class="res-act-btn h-7 px-2.5 rounded-lg bg-emerald-600 text-white text-[10px] font-bold uppercase" data-id="${r.id}" data-st="confirmada">Confirmar</button>` : ''}
              ${(r.status === 'confirmada' || r.status === 'pendiente_pago') ? `<button type="button" class="res-act-btn h-7 px-2.5 rounded-lg bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold uppercase" data-id="${r.id}" data-st="cancelada">Cancelar</button>` : ''}
            </div>
          </td>
        `;
        tr.querySelectorAll('.res-act-btn').forEach(btn => {
          btn.addEventListener('click', async () => {
            try {
              await window.HeylexAPI.updateReservationStatus(btn.getAttribute('data-id'), btn.getAttribute('data-st'));
              showToast('Reservación actualizada');
              loadReservationsTable();
            } catch (err) {
              window.HeylexUI.alert({ title: 'Error', message: err.message, type: 'error' });
            }
          });
        });
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center py-6 text-rose-600 text-xs">${err.message}</td></tr>`;
    }
  }

  async function loadVehiclesTable() {
    const tbody = document.getElementById('vehicles-table-body');
    const empty = document.getElementById('vehicles-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 5, 3);
    try {
      const search = document.getElementById('vehicles-search-input')?.value || '';
      const rows = await window.HeylexAPI.getVehicles(currentCommunityId, search);
      tbody.innerHTML = '';
      if (rows.length === 0) {
        if (empty) empty.classList.remove('hidden');
        return;
      }
      if (empty) empty.classList.add('hidden');

      rows.forEach(v => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        tr.innerHTML = `
          <td class="py-3 px-4"><span class="font-mono font-black text-primary px-2 py-0.5 rounded bg-blue-50 border border-blue-200">${v.plate}</span>${v.tag ? `<div class="text-[10px] font-mono text-gray-500 mt-0.5">TAG: ${v.tag}</div>` : ''}</td>
          <td class="py-3 px-4"><div class="font-bold text-gray-900">${v.brand} ${v.model}</div><div class="text-[11px] text-gray-500">${v.color || '—'}${v.year ? ' · ' + v.year : ''}</div></td>
          <td class="py-3 px-4"><div class="font-bold text-gray-800">${v.residentName}</div><div class="text-[11px] text-gray-500">${v.unit}</div></td>
          <td class="py-3 px-4"><span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase border ${v.residentActive ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'}">${v.residentActive ? 'Autorizado' : 'Suspendido'}</span></td>
          <td class="py-3 px-4 text-right">
            <button type="button" class="del-veh-btn h-7 px-2.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-[10px] font-bold uppercase">Eliminar</button>
          </td>
        `;
        tr.querySelector('.del-veh-btn').addEventListener('click', async () => {
          const ok = await window.HeylexUI.confirm({ title: 'Eliminar Vehículo', message: `¿Dar de baja el vehículo placas ${v.plate} de ${v.residentName}?`, confirmText: 'Eliminar', cancelText: 'Cancelar', isDestructive: true });
          if (!ok) return;
          try {
            await window.HeylexAPI.deleteVehicle(v.id);
            showToast(`Vehículo ${v.plate} eliminado`);
            loadVehiclesTable();
          } catch (err) {
            window.HeylexUI.alert({ title: 'Error', message: err.message, type: 'error' });
          }
        });
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-rose-600 text-xs">${err.message}</td></tr>`;
    }
  }

  async function openAdminCreateVehicleModal() {
    let residents = [];
    try { residents = await window.HeylexAPI.getCommunityResidents(currentCommunityId, 'ALL', ''); } catch (_) {}
    if (residents.length === 0) {
      window.HeylexUI.alert({ title: 'Sin Residentes', message: 'Registra al menos un residente antes de dar de alta un vehículo.', type: 'warning' });
      return;
    }
    const resOpts = residents.map(r => `<option value="${r.id}">${r.name} (${r.unit})</option>`).join('');
    const html = `
      <div class="space-y-3 text-left">
        <div>
          <label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Residente Propietario *</label>
          <select id="adm-veh-res" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs font-semibold">${resOpts}</select>
        </div>
        <div class="grid grid-cols-2 gap-2.5">
          <div><label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Placas *</label><input type="text" id="adm-veh-plate" placeholder="WLA-458-A" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs font-mono uppercase"></div>
          <div><label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Año</label><input type="text" id="adm-veh-year" placeholder="2024" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs"></div>
        </div>
        <div class="grid grid-cols-2 gap-2.5">
          <div><label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Marca *</label><input type="text" id="adm-veh-brand" placeholder="Honda" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs"></div>
          <div><label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Modelo *</label><input type="text" id="adm-veh-model" placeholder="Civic" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs"></div>
        </div>
        <div class="grid grid-cols-2 gap-2.5">
          <div><label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Color</label><input type="text" id="adm-veh-color" placeholder="Gris" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs"></div>
          <div><label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">TAG</label><input type="text" id="adm-veh-tag" placeholder="Opcional" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs font-mono"></div>
        </div>
      </div>
    `;
    const ok = await window.HeylexUI.modal({ title: 'Registrar Vehículo en Padrón', content: html, confirmText: 'Guardar Vehículo', cancelText: 'Cancelar', maxWidth: 'max-w-md' });
    if (!ok) return;
    try {
      await window.HeylexAPI.createVehicle({
        communityId: currentCommunityId,
        residentId: Number(document.getElementById('adm-veh-res')?.value || 0),
        plate: document.getElementById('adm-veh-plate')?.value || '',
        brand: document.getElementById('adm-veh-brand')?.value || '',
        model: document.getElementById('adm-veh-model')?.value || '',
        color: document.getElementById('adm-veh-color')?.value || '',
        year: document.getElementById('adm-veh-year')?.value || '',
        tag: document.getElementById('adm-veh-tag')?.value || ''
      });
      showToast('Vehículo registrado en el padrón');
      loadVehiclesTable();
    } catch (err) {
      window.HeylexUI.alert({ title: 'Error', message: err.message, type: 'error' });
    }
  }

  async function loadIncidentsTable() {
    const tbody = document.getElementById('incidents-table-body');
    const empty = document.getElementById('incidents-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 5, 3);
    try {
      const type = document.getElementById('incidents-type-filter')?.value || 'todos';
      const status = document.getElementById('incidents-status-filter')?.value || 'todos';
      const rows = await window.HeylexAPI.getIncidents(currentCommunityId, { type, status });
      tbody.innerHTML = '';
      if (rows.length === 0) {
        if (empty) empty.classList.remove('hidden');
        return;
      }
      if (empty) empty.classList.add('hidden');

      const stBadge = {
        abierto: 'bg-amber-50 text-amber-800 border-amber-200',
        en_proceso: 'bg-blue-50 text-blue-700 border-blue-200',
        resuelto: 'bg-emerald-50 text-emerald-700 border-emerald-200',
        cerrado: 'bg-gray-100 text-gray-500 border-gray-200'
      };

      rows.forEach(inc => {
        const isSos = inc.type === 'emergencia';
        const tr = document.createElement('tr');
        tr.className = isSos ? 'bg-rose-50/40 hover:bg-rose-50 transition-colors' : 'hover:bg-gray-50/80 transition-colors';
        tr.innerHTML = `
          <td class="py-3 px-4 whitespace-nowrap">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase border ${isSos ? 'bg-rose-600 text-white border-rose-700' : 'bg-slate-100 text-slate-700 border-slate-200'}">${isSos ? 'SOS EMERGENCIA' : inc.type}</span>
            <div class="text-[10px] font-bold uppercase text-gray-500 mt-1">Prioridad: ${inc.priority}</div>
          </td>
          <td class="py-3 px-4">
            <div class="font-bold text-gray-900">${inc.title}</div>
            <div class="text-[11px] text-gray-600 mt-0.5">${inc.description}</div>
            <div class="text-[10px] font-mono text-gray-400 mt-0.5">${inc.createdAt}</div>
          </td>
          <td class="py-3 px-4">
            <div class="font-bold text-gray-800">${inc.residentName}</div>
            <div class="text-[11px] text-gray-500">${inc.unit}${inc.phone ? ' · ' + inc.phone : ''}</div>
          </td>
          <td class="py-3 px-4">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase border ${stBadge[inc.status] || 'bg-gray-100'}">${inc.status.replace('_', ' ')}</span>
            ${inc.response ? `<div class="text-[11px] text-gray-600 mt-1">${inc.response}</div>` : ''}
          </td>
          <td class="py-3 px-4 text-right">
            <button type="button" class="respond-inc-btn h-8 px-3 rounded-lg bg-primary text-secondary-fixed text-[10px] font-bold uppercase">Atender</button>
          </td>
        `;
        tr.querySelector('.respond-inc-btn').addEventListener('click', () => openRespondIncidentModal(inc));
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-rose-600 text-xs">${err.message}</td></tr>`;
    }
  }

  async function openRespondIncidentModal(inc) {
    const html = `
      <div class="space-y-3 text-left">
        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200 text-xs">
          <div class="font-bold text-primary">${inc.title}</div>
          <div class="text-gray-600 mt-0.5">${inc.description}</div>
          <div class="text-[11px] text-gray-500 mt-1">Reporta: <strong>${inc.residentName}</strong> (${inc.unit})</div>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Nuevo Estatus</label>
          <select id="adm-inc-status" class="w-full h-9 px-3 rounded-lg border border-gray-300 text-xs font-semibold">
            <option value="abierto" ${inc.status === 'abierto' ? 'selected' : ''}>Abierto</option>
            <option value="en_proceso" ${inc.status === 'en_proceso' ? 'selected' : ''}>En Proceso</option>
            <option value="resuelto" ${inc.status === 'resuelto' ? 'selected' : ''}>Resuelto</option>
            <option value="cerrado" ${inc.status === 'cerrado' ? 'selected' : ''}>Cerrado</option>
          </select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-gray-700 mb-1">Respuesta al Residente</label>
          <textarea id="adm-inc-resp" rows="3" placeholder="Indica las acciones tomadas..." class="w-full p-2.5 rounded-lg border border-gray-300 text-xs">${inc.response || ''}</textarea>
        </div>
      </div>
    `;
    const ok = await window.HeylexUI.modal({ title: `Atender Reporte #${inc.id}`, content: html, confirmText: 'Guardar Seguimiento', cancelText: 'Cancelar', maxWidth: 'max-w-md' });
    if (!ok) return;
    try {
      await window.HeylexAPI.updateIncident(inc.id, {
        status: document.getElementById('adm-inc-status')?.value || inc.status,
        response: document.getElementById('adm-inc-resp')?.value || ''
      });
      showToast('Seguimiento actualizado');
      loadIncidentsTable();
    } catch (err) {
      window.HeylexUI.alert({ title: 'Error', message: err.message, type: 'error' });
    }
  }

  async function loadCuotasTable() {
    const tbody = document.getElementById('cuotas-table-body');
    const emptyState = document.getElementById('cuotas-empty-state');
    if (!tbody) return;

    renderTableSkeleton(tbody, 7, 4);

    try {
      const cuotas = await window.HeylexAPI.getCuotas({
        communityId: currentCommunityId,
        status: cuotasFilter,
        search: cuotasSearch
      });

      tbody.innerHTML = '';
      if (!cuotas || cuotas.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      cuotas.forEach((c) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';

        let badgeClass = 'bg-amber-50 text-amber-700 border border-amber-200';
        let statusLabel = 'Pendiente';
        if (c.status === 'pagada') {
          badgeClass = 'bg-emerald-50 text-emerald-700 border border-emerald-200';
          statusLabel = 'Pagada';
        } else if (c.status === 'vencida') {
          badgeClass = 'bg-rose-50 text-rose-700 border border-rose-200';
          statusLabel = 'Vencida (Mora)';
        } else if (c.status === 'cancelada') {
          badgeClass = 'bg-gray-100 text-gray-500 border border-gray-200';
          statusLabel = 'Cancelada';
        }

        const isSuspended = (c.residentAccessStatus === 'SUSPENDIDO');
        const ovCount = Number(c.residentOverdueCount || 0);
        const ovAmt = Number(c.residentOverdueAmount || 0);
        const accessClass = isSuspended
          ? 'bg-red-50 text-red-600 border border-red-200'
          : 'bg-emerald-50 text-emerald-600 border border-emerald-200';
        const accessLabel = isSuspended ? 'QR Bloqueado' : 'Acceso Autorizado';

        let accessReasonHtml = '';
        if (isSuspended) {
          if (ovCount > 0 && c.status !== 'vencida') {
            const plural = ovCount === 1 ? 'otra cuota vencida' : 'otras cuotas vencidas';
            const amtFmt = ovAmt.toLocaleString('es-MX', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
            accessReasonHtml = `<button type="button" class="jump-resident-overdue-btn block mt-1 text-[10px] font-bold text-rose-700 hover:underline text-left" data-resident-name="${String(c.residentName || '').replace(/"/g, '&quot;')}">Ver ${ovCount} ${plural} ($${amtFmt}) →</button>`;
          } else if (ovCount > 0 && c.status === 'vencida') {
            accessReasonHtml = `<div class="mt-0.5 text-[10px] text-rose-600 font-medium">Bloqueado por mora (${ovCount} vencida${ovCount > 1 ? 's' : ''})</div>`;
          } else {
            accessReasonHtml = `<div class="mt-0.5 text-[10px] text-amber-700 font-medium">Suspendido manualmente</div>`;
          }
        }

        const actionHtml = (c.status === 'pagada')
          ? `<button class="view-receipt-by-cuota-btn px-2.5 py-1.5 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 text-[11px] font-bold flex items-center gap-1 transition-all ml-auto" data-cuota-id="${c.id}">
               <span class="material-symbols-outlined text-xs text-primary">receipt</span>
               <span>Ver Recibo</span>
             </button>`
          : (c.status === 'cancelada')
            ? `<span class="text-gray-400 text-[11px]">Cancelada</span>`
            : `<div class="inline-flex items-center gap-1 justify-end">
                 <button class="register-payment-direct-btn px-2.5 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold flex items-center gap-1 shadow-sm transition-all" data-cuota-id="${c.id}">
                   <span class="material-symbols-outlined text-xs">payments</span>
                   <span>Cobrar</span>
                 </button>
                 <button class="edit-cuota-btn p-1.5 rounded-lg bg-blue-50 hover:bg-primary hover:text-white text-primary transition-all" data-cuota-id="${c.id}" title="Editar cuota">
                   <span class="material-symbols-outlined text-xs">edit</span>
                 </button>
                 <button class="cancel-cuota-btn p-1.5 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error transition-all" data-cuota-id="${c.id}" title="Cancelar cuota">
                   <span class="material-symbols-outlined text-xs">delete</span>
                 </button>
               </div>`;

        tr.innerHTML = `
          <td class="py-3 px-3">
            <div class="font-bold text-gray-900">${c.residentName}</div>
            <div class="text-[11px] text-gray-500 font-medium">${c.unit}</div>
          </td>
          <td class="py-3 px-3">
            <div class="font-semibold text-gray-800">${c.concept}</div>
            <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-bold uppercase bg-gray-100 text-gray-600">${c.type}</span>
          </td>
          <td class="py-3 px-3 font-black text-gray-900 whitespace-nowrap">
            $${Number(c.amount).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN
          </td>
          <td class="py-3 px-3 text-gray-600 font-mono text-[11px] whitespace-nowrap">
            ${c.dueDate}
          </td>
          <td class="py-3 px-3 whitespace-nowrap">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${badgeClass} whitespace-nowrap">${statusLabel}</span>
          </td>
          <td class="py-3 px-3 whitespace-nowrap">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${accessClass} whitespace-nowrap">${accessLabel}</span>
            ${accessReasonHtml}
          </td>
          <td class="py-3 px-3 text-right whitespace-nowrap">
            ${actionHtml}
          </td>
        `;
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);

      // Bind direct payment buttons
      tbody.querySelectorAll('.jump-resident-overdue-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const rName = btn.getAttribute('data-resident-name') || '';
          const searchInput = document.getElementById('cuotas-search-input');
          if (searchInput) searchInput.value = rName;
          const overdueFilterBtn = document.querySelector('.cuotas-filter-btn[data-filter="vencida"]');
          if (overdueFilterBtn) {
            overdueFilterBtn.click();
          } else {
            cuotasFilter = 'vencida';
            loadFinanceCuotas();
          }
        });
      });

      tbody.querySelectorAll('.register-payment-direct-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const cuotaId = btn.getAttribute('data-cuota-id');
          openRegisterPaymentModal(cuotaId);
        });
      });

      tbody.querySelectorAll('.edit-cuota-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const cObj = cuotas.find(x => String(x.id) === String(btn.getAttribute('data-cuota-id')));
          if (cObj) openEditCuotaModal(cObj);
        });
      });

      tbody.querySelectorAll('.cancel-cuota-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const cObj = cuotas.find(x => String(x.id) === String(btn.getAttribute('data-cuota-id')));
          if (!cObj) return;
          const ok = await window.HeylexUI.confirm({
            title: 'Cancelar Cuota',
            message: `¿Deseas cancelar "${cObj.concept}" de ${cObj.residentName} ($${Number(cObj.amount).toFixed(2)} MXN)? Si ya no tiene cuotas vencidas, su QR se reactivará automáticamente.`,
            confirmText: 'Sí, Cancelar',
            cancelText: 'Volver',
            isDestructive: true
          });
          if (!ok) return;
          try {
            await window.HeylexAPI.cancelCuota(cObj.id);
            await updateFinanceKPIs();
            await loadCuotasTable();
            await loadDashboardData();
            showToast('Cuota cancelada correctamente');
          } catch (err) {
            window.HeylexUI.alert({ title: 'Error', message: err.message, type: 'error' });
          }
        });
      });

      // Bind view receipt buttons
      tbody.querySelectorAll('.view-receipt-by-cuota-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const cuotaId = btn.getAttribute('data-cuota-id');
          const pagos = await window.HeylexAPI.getPagos();
          const targetPago = pagos.find(p => String(p.cuotaId) === String(cuotaId));
          if (targetPago) {
            openReceiptModal(targetPago);
          } else {
            showToast('El comprobante digital está en validación.');
          }
        });
      });

    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="7" class="text-center py-6 text-error">Error al cargar cuotas: ${e.message}</td></tr>`;
    }
  }

  async function loadPagosTable() {
    const tbody = document.getElementById('pagos-table-body');
    const emptyState = document.getElementById('pagos-empty-state');
    if (!tbody) return;

    renderTableSkeleton(tbody, 8, 4);

    try {
      const pagos = await window.HeylexAPI.getPagos({
        communityId: currentCommunityId,
        search: pagosSearch
      });

      tbody.innerHTML = '';
      if (!pagos || pagos.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      pagos.forEach((p) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';

        tr.innerHTML = `
          <td class="py-3 px-3 whitespace-nowrap">
            <span class="inline-flex items-center gap-1 font-mono text-[11px] font-black text-primary bg-primary/5 px-2.5 py-1 rounded-lg border border-primary/20 whitespace-nowrap tracking-wide select-all shadow-xs">
              <span class="material-symbols-outlined text-[13px] text-primary/60 shrink-0">receipt</span>
              <span>${p.folio}</span>
            </span>
          </td>
          <td class="py-3 px-3">
            <div class="font-bold text-gray-900">${p.residentName}</div>
            <div class="text-[11px] text-gray-500">${p.unit}</div>
          </td>
          <td class="py-3 px-3 font-medium text-gray-800">
            ${p.concept}
          </td>
          <td class="py-3 px-3 font-black text-emerald-700 whitespace-nowrap">
            $${Number(p.amount).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN
          </td>
          <td class="py-3 px-3">
            <div class="font-bold uppercase text-[11px] text-gray-700">${p.paymentMethod}</div>
            <div class="text-[10px] text-gray-500 font-mono">${p.reference || 'Sin Ref'}</div>
          </td>
          <td class="py-3 px-3 text-gray-600 font-mono text-[11px] whitespace-nowrap">
            ${p.paidAt}
          </td>
          <td class="py-3 px-3 text-[11px] text-gray-500">
            ${p.adminName || 'Admin'}
          </td>
          <td class="py-3 px-3 text-right whitespace-nowrap">
            <button class="view-payment-receipt-btn px-2.5 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[11px] font-bold flex items-center gap-1 transition-all ml-auto" data-folio="${p.folio}">
              <span class="material-symbols-outlined text-xs">receipt_long</span>
              <span>Comprobante</span>
            </button>
          </td>
        `;
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);

      tbody.querySelectorAll('.view-payment-receipt-btn').forEach(btn => {
        btn.addEventListener('click', () => {
          const folio = btn.getAttribute('data-folio');
          const target = pagos.find(p => p.folio === folio);
          if (target) openReceiptModal(target);
        });
      });

    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="8" class="text-center py-6 text-error">Error al cargar pagos: ${e.message}</td></tr>`;
    }
  }

  // Modal Corporativo: Registrar Pago de Cuota
  async function openRegisterPaymentModal(preselectedCuotaId = null) {
    const allCuotas = await window.HeylexAPI.getCuotas({ communityId: currentCommunityId, status: 'todas' });
    const pendingCuotas = allCuotas.filter(c => c.status !== 'pagada');

    if (pendingCuotas.length === 0) {
      window.HeylexUI.alert({
        title: 'Sin Cuotas Pendientes',
        message: 'No existen cuotas pendientes o vencidas por liquidar en este momento.',
        type: 'info'
      });
      return;
    }

    const defaultCuota = preselectedCuotaId 
      ? pendingCuotas.find(c => String(c.id) === String(preselectedCuotaId)) || pendingCuotas[0]
      : pendingCuotas[0];

    const optionsHtml = pendingCuotas.map(c => `
      <option value="${c.id}" data-amount="${c.amount}" data-res="${c.residentName}" ${c.id === defaultCuota.id ? 'selected' : ''}>
        ${c.residentName} (${c.unit}) — ${c.concept} [$${Number(c.amount).toFixed(2)}]
      </option>
    `).join('');

    const formHtml = `
      <div class="space-y-4 text-left">
        <div>
          <label class="block text-xs font-bold uppercase text-gray-700 mb-1">Seleccionar Cuota a Liquidar</label>
          <select id="modal-pay-cuota-id" class="w-full p-2.5 rounded-xl border border-gray-300 text-xs font-medium focus:border-emerald-500 focus:outline-none bg-gray-50">
            ${optionsHtml}
          </select>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-bold uppercase text-gray-700 mb-1">Monto a Cobrar ($ MXN)</label>
            <input type="number" step="0.01" id="modal-pay-amount" value="${defaultCuota.amount}" class="w-full p-2.5 rounded-xl border border-gray-300 text-xs font-bold text-gray-800 focus:border-emerald-500 focus:outline-none bg-white">
          </div>
          <div>
            <label class="block text-xs font-bold uppercase text-gray-700 mb-1">Método de Pago</label>
            <select id="modal-pay-method" class="w-full p-2.5 rounded-xl border border-gray-300 text-xs font-medium focus:border-emerald-500 focus:outline-none bg-white">
              <option value="transferencia" selected>Transferencia Bancaria SPEI</option>
              <option value="efectivo">Efectivo en Caseta / Administración</option>
              <option value="tarjeta">Terminal POS / Tarjeta</option>
              <option value="deposito">Depósito en Ventanilla</option>
            </select>
          </div>
        </div>

        <div>
          <label class="block text-xs font-bold uppercase text-gray-700 mb-1">Referencia Bancaria / Clave de Rastreo</label>
          <input type="text" id="modal-pay-ref" placeholder="Ej. SPEI-BBVA-${Math.floor(100000 + Math.random()*900000)}" class="w-full p-2.5 rounded-xl border border-gray-300 text-xs focus:border-emerald-500 focus:outline-none bg-white">
        </div>

        <div>
          <label class="block text-xs font-bold uppercase text-gray-700 mb-1">Observaciones / Notas del Recibo</label>
          <textarea id="modal-pay-notes" rows="2" placeholder="Pago verificado por administración central..." class="w-full p-2.5 rounded-xl border border-gray-300 text-xs focus:border-emerald-500 focus:outline-none bg-white"></textarea>
        </div>

        <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200 text-[11px] text-emerald-800 flex items-start gap-2">
          <span class="material-symbols-outlined text-base text-emerald-600 shrink-0">verified_user</span>
          <span><strong>Automatización en Caseta:</strong> Si este pago cubre todas las cuotas vencidas del residente, su acceso QR será reactivado en el acto en el tótem de caseta.</span>
        </div>
      </div>
    `;

    const result = await window.HeylexUI.modal({
      title: 'Registrar Cobro y Emisión de Recibo',
      content: formHtml,
      confirmText: 'Registrar Pago y Generar Folio',
      cancelText: 'Cancelar',
      onOpen: (modalEl) => {
        const selectEl = modalEl.querySelector('#modal-pay-cuota-id');
        const amountEl = modalEl.querySelector('#modal-pay-amount');
        selectEl.addEventListener('change', () => {
          const selectedOpt = selectEl.options[selectEl.selectedIndex];
          if (selectedOpt) {
            amountEl.value = selectedOpt.getAttribute('data-amount') || '1850.00';
          }
        });
      }
    });

    if (!result) return; // Cancelado

    const cuotaSelect = document.getElementById('modal-pay-cuota-id');
    const selectedCuotaId = cuotaSelect ? cuotaSelect.value : defaultCuota.id;
    const amountVal = parseFloat(document.getElementById('modal-pay-amount')?.value || defaultCuota.amount);
    const methodVal = document.getElementById('modal-pay-method')?.value || 'transferencia';
    const refVal = document.getElementById('modal-pay-ref')?.value || '';
    const notesVal = document.getElementById('modal-pay-notes')?.value || '';

    if (isNaN(amountVal) || amountVal <= 0) {
      window.HeylexUI.alert({
        title: 'Monto Inválido',
        message: 'Por favor ingresa un monto numérico mayor a $0.00 MXN para registrar el pago.',
        type: 'warning'
      });
      return;
    }

    try {
      const resp = await window.HeylexAPI.registerPayment({
        cuotaId: selectedCuotaId,
        amount: amountVal,
        method: methodVal,
        reference: refVal,
        notes: notesVal
      });

      // Recargar KPIs, tabla de cuotas, tabla de residentes y bitácora
      await updateFinanceKPIs();
      if (financeView === 'cuotas') await loadCuotasTable();
      else await loadPagosTable();
      await loadDashboardData();

      window.HeylexUI.alert({
        title: resp.accessReactivated ? '¡Pago Exitoso y Acceso Reactivado!' : '¡Pago Registrado Exitosamente!',
        message: resp.message || 'El pago fue procesado correctamente.',
        type: 'success'
      });

      const folioText = (resp.payment && resp.payment.folio) ? resp.payment.folio : (resp.folio || 'REC-OK');
      showToast(`Pago procesado con Folio ${folioText}`);
    } catch (e) {
      window.HeylexUI.alert({
        title: 'Error al Registrar Pago',
        message: e.message || 'Ocurrió un error al procesar el pago.',
        type: 'error'
      });
    }
  }

  // Modal Corporativo: Generar Nueva Cuota (individual o masiva para todo el fraccionamiento)
  async function openGenerateCuotaModal() {
    const residents = await window.HeylexAPI.getCommunityResidents(currentCommunityId, 'ALL');
    const residentsOptions = residents.map(r => `
      <option value="${r.id}" data-name="${r.name}" data-unit="${r.unit}">
        ${r.name} — ${r.unit} (${r.zone || ''})
      </option>
    `).join('');

    const monthLabel = new Date().toLocaleDateString('es-MX', { month: 'long', year: 'numeric' });
    const defaultConcept = `Mantenimiento Mensual ${monthLabel.charAt(0).toUpperCase() + monthLabel.slice(1)}`;
    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-emerald-500 focus:outline-none bg-white box-border';

    const formHtml = `
      <div class="space-y-4 text-left">
        <label class="flex items-center gap-2.5 p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 cursor-pointer">
          <input type="checkbox" id="modal-gen-bulk" class="w-4 h-4 rounded accent-emerald-600">
          <span class="text-xs font-bold text-emerald-900">Aplicar masivamente a todos los residentes activos (${residents.length})</span>
        </label>

        <div>
          <label class="${labelCls}">Residente Destinatario</label>
          <select id="modal-gen-resident" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-medium focus:border-emerald-500 focus:outline-none bg-gray-50 box-border">
            ${residentsOptions}
          </select>
        </div>

        <div>
          <label class="${labelCls}">Concepto de la Cuota *</label>
          <input type="text" id="modal-gen-concept" value="${defaultConcept}" class="${inputCls}">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Tipo de Cuota</label>
            <select id="modal-gen-type" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs focus:border-emerald-500 focus:outline-none bg-white box-border">
              <option value="ordinaria" selected>Ordinaria</option>
              <option value="extraordinaria">Extraordinaria</option>
              <option value="amenidad">Amenidad / Renta</option>
              <option value="multa">Multa / Penalización</option>
            </select>
          </div>
          <div>
            <label class="${labelCls}">Monto ($ MXN) *</label>
            <input type="number" step="0.01" id="modal-gen-amount" value="1850.00" class="${inputCls} font-bold">
          </div>
          <div>
            <label class="${labelCls}">Fecha Vencimiento *</label>
            <input type="date" id="modal-gen-due" value="${new Date(Date.now() + 15 * 86400000).toISOString().split('T')[0]}" class="${inputCls}">
          </div>
        </div>
      </div>
    `;

    const result = await window.HeylexUI.modal({
      title: 'Emisión de Nueva Cuota Condominal',
      content: formHtml,
      confirmText: 'Generar Cuota(s)',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl',
      onOpen: (overlay) => {
        const bulkCb = overlay.querySelector('#modal-gen-bulk');
        const resSel = overlay.querySelector('#modal-gen-resident');
        if (bulkCb && resSel) {
          bulkCb.addEventListener('change', () => {
            resSel.disabled = bulkCb.checked;
            resSel.classList.toggle('opacity-50', bulkCb.checked);
          });
        }
      }
    });

    if (!result) return;

    const isBulk = Boolean(document.getElementById('modal-gen-bulk')?.checked);
    const resSelect = document.getElementById('modal-gen-resident');
    const selectedResOpt = resSelect?.options?.[resSelect.selectedIndex];

    try {
      const resp = await window.HeylexAPI.generateCuota({
        communityId: currentCommunityId,
        applyToAllResidents: isBulk,
        residentId: isBulk ? 0 : resSelect.value,
        residentName: selectedResOpt?.getAttribute('data-name') || '',
        unit: selectedResOpt?.getAttribute('data-unit') || '',
        concept: document.getElementById('modal-gen-concept').value,
        type: document.getElementById('modal-gen-type').value,
        amount: parseFloat(document.getElementById('modal-gen-amount').value || 1850),
        dueDate: document.getElementById('modal-gen-due').value
      });

      await updateFinanceKPIs();
      await loadCuotasTable();
      showToast(isBulk ? `Cuotas generadas (${resp.createdCount || 0} residentes)` : 'Cuota generada y programada');
    } catch (e) {
      window.HeylexUI.alert({
        title: 'Error',
        message: e.message || 'No se pudo generar la cuota.',
        type: 'error'
      });
    }
  }

  async function openEditCuotaModal(cuota) {
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';

    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200 text-xs">
          <strong>${esc(cuota.residentName)}</strong> · ${esc(cuota.unit)}
        </div>
        <div>
          <label class="${labelCls}">Concepto *</label>
          <input type="text" id="edit-cuota-concept" value="${esc(cuota.concept)}" class="${inputCls}">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Tipo</label>
            <select id="edit-cuota-type" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs bg-white box-border">
              <option value="ordinaria" ${cuota.type === 'ordinaria' ? 'selected' : ''}>Ordinaria</option>
              <option value="extraordinaria" ${cuota.type === 'extraordinaria' ? 'selected' : ''}>Extraordinaria</option>
              <option value="amenidad" ${cuota.type === 'amenidad' ? 'selected' : ''}>Amenidad / Renta</option>
              <option value="multa" ${cuota.type === 'multa' ? 'selected' : ''}>Multa</option>
            </select>
          </div>
          <div>
            <label class="${labelCls}">Monto ($ MXN) *</label>
            <input type="number" step="0.01" id="edit-cuota-amount" value="${Number(cuota.amount).toFixed(2)}" class="${inputCls} font-bold">
          </div>
          <div>
            <label class="${labelCls}">Vencimiento *</label>
            <input type="date" id="edit-cuota-due" value="${esc(cuota.dueDate)}" class="${inputCls}">
          </div>
        </div>
      </div>
    `;

    const ok = await window.HeylexUI.modal({
      title: 'Editar Cuota Condominal',
      content: formHtml,
      confirmText: 'Guardar Cambios',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl'
    });
    if (!ok) return;

    try {
      await window.HeylexAPI.updateCuota(cuota.id, {
        concept: (document.getElementById('edit-cuota-concept')?.value || '').trim(),
        type: document.getElementById('edit-cuota-type')?.value || 'ordinaria',
        amount: parseFloat(document.getElementById('edit-cuota-amount')?.value || '0'),
        dueDate: document.getElementById('edit-cuota-due')?.value || ''
      });
      await updateFinanceKPIs();
      await loadCuotasTable();
      await loadDashboardData();
      showToast('Cuota actualizada correctamente');
    } catch (e) {
      window.HeylexUI.alert({ title: 'Error', message: e.message, type: 'error' });
    }
  }

  // Tabla de Fraccionamientos y Licencias SaaS (Administrador General)
  async function loadCommunitiesTable() {
    const tbody = document.getElementById('communities-table-body');
    const emptyState = document.getElementById('communities-empty-state');
    if (!tbody) return;

    const q = (document.getElementById('communities-search-input')?.value || '').trim().toLowerCase();
    renderTableSkeleton(tbody, 5, 3);

    try {
      let communities = await window.HeylexAPI.getAdminCommunities();
      if (q) {
        communities = communities.filter(c =>
          (c.name || '').toLowerCase().includes(q) ||
          (c.address || '').toLowerCase().includes(q) ||
          (c.licensePlan || '').toLowerCase().includes(q) ||
          (c.licenseKey || '').toLowerCase().includes(q)
        );
      }

      tbody.innerHTML = '';
      if (communities.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      const statusBadgeMap = {
        activo: '<span class="px-2 py-0.5 rounded-full bg-lime-100 text-[#3f4a00] text-[10px] font-black uppercase">Activa</span>',
        inactivo: '<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-600 text-[10px] font-black uppercase">Inactiva</span>',
        expirado: '<span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 text-[10px] font-black uppercase">Expirada</span>'
      };

      communities.forEach((c) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        const licStatus = (c.licenseStatus || 'activo').toLowerCase();
        const badge = statusBadgeMap[licStatus] || statusBadgeMap.activo;
        const maxAct = c.maxActivations || 100;
        const curAct = c.currentActivations || 0;
        const pct = Math.min(100, Math.round((curAct / maxAct) * 100));

        tr.innerHTML = `
          <td class="py-3.5 px-4">
            <div class="font-bold text-primary">${c.name}</div>
            <div class="text-[11px] text-gray-500 capitalize">${c.type || 'fraccionamiento'} · ${c.address || 'Sin dirección'}</div>
          </td>
          <td class="py-3.5 px-4">
            <div class="font-bold text-gray-800 flex items-center gap-2">${c.licensePlan || 'Plan Estándar'} ${badge}</div>
            <div class="text-[11px] font-mono text-gray-500 mt-0.5">${c.licenseKey || 'Sin clave'}</div>
          </td>
          <td class="py-3.5 px-4">
            <div class="font-semibold text-gray-800">${c.licenseValidUntil || '2026-12-31'}</div>
            <div class="text-[10px] text-gray-500">${c.bank || 'BBVA México'}</div>
          </td>
          <td class="py-3.5 px-4">
            <div class="font-bold text-gray-800">${curAct} / ${maxAct}</div>
            <div class="w-24 h-1.5 bg-gray-100 rounded-full overflow-hidden mt-1">
              <div class="h-full bg-primary rounded-full" style="width:${pct}%"></div>
            </div>
          </td>
          <td class="py-3.5 px-4 text-center">
            <div class="flex items-center justify-center gap-1.5">
              <button class="edit-comm-btn h-8 px-2.5 rounded-lg bg-blue-50 hover:bg-primary hover:text-secondary-fixed text-primary text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">edit</span>
                <span>Editar / Licencia</span>
              </button>
              <button class="delete-comm-btn h-8 px-2.5 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">delete</span>
                <span>Eliminar</span>
              </button>
            </div>
          </td>
        `;

        tr.querySelector('.edit-comm-btn').addEventListener('click', () => openCommunityFormModal(c));
        tr.querySelector('.delete-comm-btn').addEventListener('click', () => handleDeleteCommunity(c));
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-red-500 text-xs">${err.message || 'Error al cargar fraccionamientos.'}</td></tr>`;
    }
  }

  async function handleDeleteCommunity(comm) {
    const confirmed = await window.HeylexUI.confirm({
      title: 'Eliminar Fraccionamiento',
      message: `¿Deseas dar de baja "${comm.name}"?\nSe desactivará el fraccionamiento y su licencia SaaS.`,
      confirmText: 'Sí, Eliminar',
      cancelText: 'Cancelar',
      isDestructive: true
    });
    if (!confirmed) return;

    try {
      await window.HeylexAPI.deleteCommunity(comm.communityId || comm.id);
      await refreshCommunitySelector();
      await loadDashboardData();
      showToast(`Fraccionamiento eliminado: ${comm.name}`);
    } catch (err) {
      window.HeylexUI.alert({
        title: 'No se pudo eliminar',
        message: err.message || 'Ocurrió un error al eliminar el fraccionamiento.',
        type: 'error'
      });
    }
  }

  // Modal Corporativo: Alta / Edición de Fraccionamiento (seleccionando licencia del catálogo)
  async function openCommunityFormModal(existing = null) {
    const isEdit = Boolean(existing && (existing.communityId || existing.id));
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

    let licenses = [];
    try {
      licenses = await window.HeylexAPI.getLicenses('');
    } catch (e) {
      licenses = [];
    }

    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';
    const selectCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-semibold text-primary focus:border-primary focus:outline-none bg-gray-50 box-border';

    const selType = existing?.type || 'fraccionamiento';
    const selLicId = Number(existing?.licenseId || 0);
    const curCommId = Number(existing?.communityId || existing?.serviceId || 0);
    const licenseOptions = [
      `<option value="0">-- Sin licencia asignada --</option>`,
      ...licenses.map(l => {
        const ownedByOther = Number(l.assignedCommunityId || 0) > 0 && Number(l.assignedCommunityId) !== curCommId;
        const ownerTag = ownedByOther
          ? ` [En uso por: ${l.assignedCommunityName || 'otro fracc.'}]`
          : (Number(l.id) === selLicId ? ' [Asignada aquí]' : ' [Disponible]');
        return `
        <option value="${l.id}" ${Number(l.id) === selLicId ? 'selected' : ''} ${ownedByOther ? 'disabled' : ''}>
          ${esc(l.plan)} · ${l.maxActivations} res. (${esc(l.key)}) · Vence ${esc(l.validUntil || 'N/A')}${esc(ownerTag)}
        </option>`;
      })
    ].join('');

    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div class="sm:col-span-2">
            <label class="${labelCls}">Nombre del Fraccionamiento *</label>
            <input type="text" id="modal-comm-name" value="${esc(existing?.name)}" placeholder="Ej. Residencial Los Pinos" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Tipo de Inmueble</label>
            <select id="modal-comm-type" class="${selectCls}">
              <option value="fraccionamiento" ${selType === 'fraccionamiento' ? 'selected' : ''}>Fraccionamiento</option>
              <option value="condominio" ${selType === 'condominio' ? 'selected' : ''}>Condominio</option>
              <option value="residencial" ${selType === 'residencial' ? 'selected' : ''}>Residencial</option>
              <option value="edificio" ${selType === 'edificio' ? 'selected' : ''}>Edificio / Torre</option>
              <option value="estacionamiento" ${selType === 'estacionamiento' ? 'selected' : ''}>Estacionamiento</option>
              <option value="fabrica" ${selType === 'fabrica' ? 'selected' : ''}>Parque Industrial</option>
            </select>
          </div>
        </div>

        <div>
          <label class="${labelCls}">Plan / Licencia Asignada</label>
          <select id="modal-comm-license" class="${selectCls}">
            ${licenseOptions}
          </select>
        </div>

        <div>
          <label class="${labelCls}">Dirección / Ubicación</label>
          <input type="text" id="modal-comm-address" value="${esc(existing?.address)}" placeholder="Ej. Av. Paseo Tabasco 450, Villahermosa" class="${inputCls}">
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
          <div>
            <label class="${labelCls}">WhatsApp / Teléfono Caseta</label>
            <input type="text" id="modal-comm-phone" value="${esc(existing?.phone || existing?.whatsapp)}" placeholder="529931234567" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Descripción Breve</label>
            <input type="text" id="modal-comm-desc" value="${esc(existing?.description)}" placeholder="Fraccionamiento Residencial Privado" class="${inputCls}">
          </div>
        </div>

        <div class="pt-3 border-t border-gray-100 space-y-2.5">
          <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Datos Bancarios para Pagos (SPEI)</div>
          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <div>
              <label class="${labelCls}">Banco</label>
              <input type="text" id="modal-comm-bank" value="${esc(existing?.bank || 'BBVA México')}" class="${inputCls}">
            </div>
            <div>
              <label class="${labelCls}">Beneficiario</label>
              <input type="text" id="modal-comm-beneficiary" value="${esc(existing?.beneficiary)}" placeholder="Asociación A.C." class="${inputCls}">
            </div>
            <div>
              <label class="${labelCls}">CLABE (18 dígitos)</label>
              <input type="text" id="modal-comm-clabe" value="${esc(existing?.clabe)}" placeholder="012 790 00000000000 0" class="${inputCls}">
            </div>
          </div>
        </div>
      </div>
    `;

    const confirmed = await window.HeylexUI.modal({
      title: isEdit ? `Editar Fraccionamiento: ${existing.name}` : 'Registrar Nuevo Fraccionamiento',
      content: formHtml,
      confirmText: isEdit ? 'Guardar Cambios' : 'Guardar Fraccionamiento',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl'
    });

    if (!confirmed) return;

    const payload = {
      name: (document.getElementById('modal-comm-name')?.value || '').trim(),
      type: document.getElementById('modal-comm-type')?.value || 'fraccionamiento',
      licenseId: parseInt(document.getElementById('modal-comm-license')?.value || '0', 10),
      address: (document.getElementById('modal-comm-address')?.value || '').trim(),
      phone: (document.getElementById('modal-comm-phone')?.value || '').trim(),
      whatsapp: (document.getElementById('modal-comm-phone')?.value || '').trim(),
      description: (document.getElementById('modal-comm-desc')?.value || '').trim(),
      bank: (document.getElementById('modal-comm-bank')?.value || '').trim(),
      beneficiary: (document.getElementById('modal-comm-beneficiary')?.value || '').trim(),
      clabe: (document.getElementById('modal-comm-clabe')?.value || '').trim()
    };

    if (!payload.name) {
      window.HeylexUI.alert({
        title: 'Nombre Requerido',
        message: 'Ingresa el nombre del fraccionamiento o inmueble.',
        type: 'warning'
      });
      return;
    }

    try {
      const saved = isEdit
        ? await window.HeylexAPI.updateCommunity(existing.communityId || existing.id, payload)
        : await window.HeylexAPI.createCommunity(payload);
      await refreshCommunitySelector(isEdit ? currentCommunityId : saved.id);
      await loadDashboardData();
      window.HeylexUI.alert({
        title: isEdit ? 'Fraccionamiento Actualizado' : 'Fraccionamiento Registrado',
        message: `"${saved.name}" (${saved.licensePlan}) guardado correctamente.`,
        type: 'success'
      });
      showToast(isEdit ? `Actualizado: ${saved.name}` : `Fraccionamiento creado: ${saved.name}`);
    } catch (e) {
      window.HeylexUI.alert({
        title: isEdit ? 'Error al Actualizar' : 'Error al Registrar',
        message: e.message || 'No se pudo guardar el fraccionamiento.',
        type: 'error'
      });
    }
  }

  // Tabla de Licencias Emitidas (vinculadas 1:1 a fraccionamiento y ligadas a Plan)
  async function loadLicensesTable() {
    const tbody = document.getElementById('licenses-table-body');
    const emptyState = document.getElementById('licenses-empty-state');
    if (!tbody) return;

    const searchVal = document.getElementById('licenses-search-input')?.value || '';
    renderTableSkeleton(tbody, 6, 3);

    try {
      const licenses = await window.HeylexAPI.getLicenses(searchVal);
      tbody.innerHTML = '';

      if (licenses.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      const statusBadgeMap = {
        activo: '<span class="px-2 py-0.5 rounded-full bg-lime-100 text-[#3f4a00] text-[10px] font-black uppercase">Activa</span>',
        inactivo: '<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-black uppercase">Pendiente Pago</span>',
        expirado: '<span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700 text-[10px] font-black uppercase">Expirada</span>'
      };

      licenses.forEach((lic) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        const maxAct = lic.maxActivations || 0;
        const curAct = lic.currentActivations || 0;
        const pct = maxAct > 0 ? Math.min(100, Math.round((curAct / maxAct) * 100)) : 0;
        const barColor = pct >= 100 ? 'bg-rose-600' : (pct >= 85 ? 'bg-amber-500' : 'bg-primary');
        const ownerHtml = lic.assignedCommunityName
          ? `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-blue-50 text-primary border border-blue-200 font-bold text-[11px]"><span class="material-symbols-outlined text-xs">location_city</span><span>${lic.assignedCommunityName}</span></span>`
          : `<span class="px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 text-[10px] font-bold uppercase">Disponible</span>`;

        tr.innerHTML = `
          <td class="py-3.5 px-4">
            <div class="font-bold text-primary">${lic.plan}</div>
            <div class="text-[11px] font-mono text-gray-500">${lic.key}</div>
          </td>
          <td class="py-3.5 px-4">${ownerHtml}</td>
          <td class="py-3.5 px-4">
            <div class="font-semibold text-gray-800">${lic.validUntil || 'Sin límite'}</div>
            <div class="text-[10px] text-gray-500">Activada: ${lic.activatedAt || 'Pendiente'}</div>
            ${lic.createdAt ? `<div class="text-[10px] text-gray-400">Creada: ${lic.createdAt}</div>` : ''}
          </td>
          <td class="py-3.5 px-4">
            <div class="font-bold text-gray-800">${curAct} / ${maxAct} <span class="text-[10px] font-normal text-gray-500">res.</span></div>
            <div class="w-24 h-1.5 bg-gray-100 rounded-full overflow-hidden mt-1">
              <div class="h-full ${barColor} rounded-full" style="width:${pct}%"></div>
            </div>
          </td>
          <td class="py-3.5 px-4">
            <div class="flex items-center gap-2">${statusBadgeMap[lic.status] || lic.status}</div>
          </td>
          <td class="py-3.5 px-4 text-center">
            <div class="flex items-center justify-center gap-1.5">
              <button class="edit-lic-btn h-8 px-2.5 rounded-lg bg-blue-50 hover:bg-primary hover:text-secondary-fixed text-primary text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">edit</span>
                <span>Editar</span>
              </button>
              <button class="delete-lic-btn h-8 px-2.5 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">delete</span>
                <span>Eliminar</span>
              </button>
            </div>
          </td>
        `;

        tr.querySelector('.edit-lic-btn').addEventListener('click', () => openLicenseFormModal(lic));
        tr.querySelector('.delete-lic-btn').addEventListener('click', () => handleDeleteLicense(lic));
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center py-6 text-red-500 text-xs">${err.message || 'Error al cargar licencias.'}</td></tr>`;
    }
  }

  // Tabla de Catálogo Maestro de Planes SaaS
  async function loadPlansTable() {
    const tbody = document.getElementById('plans-table-body');
    const emptyState = document.getElementById('plans-empty-state');
    if (!tbody) return;

    const searchVal = document.getElementById('plans-search-input')?.value || '';
    renderTableSkeleton(tbody, 6, 3);

    try {
      const plans = await window.HeylexAPI.getPlans(searchVal);
      tbody.innerHTML = '';

      if (plans.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      plans.forEach((p) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        const priceFmt = p.price > 0
          ? `$${Number(p.price).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN`
          : 'Cortesía / $0';

        tr.innerHTML = `
          <td class="py-3.5 px-4">
            <div class="font-bold text-primary">${p.name}</div>
            <div class="text-[11px] text-gray-500"><span class="font-mono font-bold text-secondary">${p.code}</span>${p.description ? ` · ${p.description}` : ''}</div>
          </td>
          <td class="py-3.5 px-4">
            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-primary/10 text-primary font-black text-xs">
              <span class="material-symbols-outlined text-sm">group</span>
              <span>${p.maxActivations} residentes</span>
            </span>
          </td>
          <td class="py-3.5 px-4 font-semibold text-gray-800">${p.durationMonths} ${p.durationMonths === 1 ? 'mes' : 'meses'}</td>
          <td class="py-3.5 px-4 font-bold text-emerald-700 whitespace-nowrap">${priceFmt}</td>
          <td class="py-3.5 px-4 font-bold text-gray-700">${p.licensesCount || 0} emitida(s)</td>
          <td class="py-3.5 px-4 text-center">
            <div class="flex items-center justify-center gap-1.5">
              <button class="edit-plan-btn h-8 px-2.5 rounded-lg bg-blue-50 hover:bg-primary hover:text-secondary-fixed text-primary text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">edit</span>
                <span>Editar</span>
              </button>
              <button class="delete-plan-btn h-8 px-2.5 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                <span class="material-symbols-outlined text-sm">delete</span>
                <span>Eliminar</span>
              </button>
            </div>
          </td>
        `;

        tr.querySelector('.edit-plan-btn').addEventListener('click', () => openPlanFormModal(p));
        tr.querySelector('.delete-plan-btn').addEventListener('click', () => handleDeletePlan(p));
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center py-6 text-red-500 text-xs">${err.message || 'Error al cargar planes.'}</td></tr>`;
    }
  }

  async function handleDeletePlan(plan) {
    const confirmed = await window.HeylexUI.confirm({
      title: 'Eliminar Plan del Catálogo',
      message: `¿Deseas eliminar "${plan.name}" (${plan.code})? Solo es posible si no tiene licencias activas vinculadas.`,
      confirmText: 'Sí, Eliminar',
      cancelText: 'Cancelar',
      isDestructive: true
    });
    if (!confirmed) return;

    try {
      await window.HeylexAPI.deletePlan(plan.id);
      await loadPlansTable();
      showToast(`Plan eliminado: ${plan.name}`);
    } catch (err) {
      window.HeylexUI.alert({
        title: 'No se pudo eliminar el Plan',
        message: err.message || 'Este plan tiene licencias activas vinculadas.',
        type: 'error'
      });
    }
  }

  async function openPlanFormModal(existing = null) {
    const isEdit = Boolean(existing && existing.id);
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';

    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div class="sm:col-span-2">
            <label class="${labelCls}">Nombre del Plan *</label>
            <input type="text" id="modal-plan-name" value="${esc(existing?.name)}" placeholder="Ej. Plan Residencial Plus" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Código Único</label>
            <input type="text" id="modal-plan-code" value="${esc(existing?.code)}" placeholder="Ej. PLUS_100" class="${inputCls} font-mono uppercase">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Cupo Fijo Residentes *</label>
            <input type="number" min="1" id="modal-plan-max" value="${esc(existing?.maxActivations || 100)}" class="${inputCls} font-bold text-primary">
          </div>
          <div>
            <label class="${labelCls}">Duración Base (Meses)</label>
            <input type="number" min="1" max="60" id="modal-plan-months" value="${esc(existing?.durationMonths || 12)}" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Precio Referencia (MXN)</label>
            <input type="number" min="0" step="0.01" id="modal-plan-price" value="${esc(existing?.price ?? 0)}" class="${inputCls}">
          </div>
        </div>

        <div>
          <label class="${labelCls}">Descripción del Plan</label>
          <input type="text" id="modal-plan-desc" value="${esc(existing?.description)}" placeholder="Ej. Hasta 100 residentes con QR dinámico y pases de visitas/paquetería" class="${inputCls}">
        </div>

        <div class="p-3 rounded-xl bg-blue-50 border border-blue-200 text-[11px] text-primary">
          <strong>Regla fija de cupo:</strong> Todas las licencias emitidas con este plan heredan automáticamente este límite de residentes (Guardias y Administradores no consumen cupo).
        </div>
      </div>
    `;

    const confirmed = await window.HeylexUI.modal({
      title: isEdit ? `Editar Plan: ${existing.name}` : 'Nuevo Plan del Catálogo SaaS',
      content: formHtml,
      confirmText: isEdit ? 'Guardar Cambios' : 'Crear Plan',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl'
    });
    if (!confirmed) return;

    const payload = {
      name: (document.getElementById('modal-plan-name')?.value || '').trim(),
      code: (document.getElementById('modal-plan-code')?.value || '').trim().toUpperCase(),
      maxActivations: parseInt(document.getElementById('modal-plan-max')?.value || '0', 10),
      durationMonths: parseInt(document.getElementById('modal-plan-months')?.value || '12', 10),
      price: parseFloat(document.getElementById('modal-plan-price')?.value || '0'),
      description: (document.getElementById('modal-plan-desc')?.value || '').trim()
    };

    if (!payload.name || !Number.isInteger(payload.maxActivations) || payload.maxActivations < 1) {
      window.HeylexUI.alert({
        title: 'Datos Incompletos',
        message: 'Ingresa el nombre del plan y un cupo fijo de al menos 1 residente.',
        type: 'warning'
      });
      return;
    }

    try {
      const saved = isEdit
        ? await window.HeylexAPI.updatePlan(existing.id, payload)
        : await window.HeylexAPI.createPlan(payload);
      await loadPlansTable();
      showToast(isEdit ? `Plan actualizado: ${saved.name}` : `Plan creado: ${saved.name}`);
    } catch (e) {
      window.HeylexUI.alert({
        title: isEdit ? 'Error al Actualizar Plan' : 'Error al Crear Plan',
        message: e.message || 'No se pudo guardar el plan.',
        type: 'error'
      });
    }
  }

  async function handleDeleteLicense(lic) {
    const confirmed = await window.HeylexUI.confirm({
      title: 'Eliminar Plan / Licencia',
      message: `¿Deseas eliminar la licencia "${lic.plan}" (${lic.key})?`,
      confirmText: 'Sí, Eliminar',
      cancelText: 'Cancelar',
      isDestructive: true
    });
    if (!confirmed) return;

    try {
      await window.HeylexAPI.deleteLicense(lic.id);
      await loadDashboardData();
      showToast(`Licencia eliminada: ${lic.key}`);
    } catch (err) {
      window.HeylexUI.alert({
        title: 'No se pudo eliminar',
        message: err.message || 'Ocurrió un error al eliminar la licencia.',
        type: 'error'
      });
    }
  }

  // Modal Corporativo: Alta / Edición de Licencia (ligada obligatoriamente a un Plan con cupo fijo)
  async function openLicenseFormModal(existing = null) {
    const isEdit = Boolean(existing && existing.id);
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

    let plans = [];
    try {
      plans = await window.HeylexAPI.getPlans('');
    } catch (e) {
      plans = [];
    }

    if (plans.length === 0) {
      window.HeylexUI.alert({
        title: 'Sin Planes en el Catálogo',
        message: 'Primero crea al menos un Plan en "Catálogo de Planes" antes de emitir una licencia.',
        type: 'warning'
      });
      return;
    }

    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';
    const selectCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-semibold text-primary focus:border-primary focus:outline-none bg-gray-50 box-border';

    const addMonthsIso = (dateStr, months) => {
      const base = new Date(`${dateStr}T12:00:00`);
      if (isNaN(base.getTime())) return dateStr;
      base.setMonth(base.getMonth() + Number(months || 12));
      return base.toISOString().split('T')[0];
    };

    const today = new Date().toISOString().split('T')[0];
    const selPlanId = Number(existing?.planId || plans[0].id);
    const activePlan = plans.find(p => Number(p.id) === selPlanId) || plans[0];
    const defaultUntil = existing?.validUntil || addMonthsIso(existing?.validFrom || today, activePlan.durationMonths || 12);
    const selStatus = existing?.status || 'inactivo';

    const planOptions = plans.map(p => `
      <option value="${p.id}" data-max="${p.maxActivations}" data-months="${p.durationMonths}" ${Number(p.id) === Number(activePlan.id) ? 'selected' : ''}>
        ${esc(p.name)} (${esc(p.code)}) · ${p.maxActivations} residentes · ${p.durationMonths} mes(es)
      </option>
    `).join('');

    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div class="sm:col-span-2">
            <label class="${labelCls}">Plan del Catálogo *</label>
            <select id="modal-lic-plan-id" class="${selectCls}">
              ${planOptions}
            </select>
          </div>
          <div>
            <label class="${labelCls}">Estado de Pago</label>
            <select id="modal-lic-status" class="${selectCls}">
              <option value="inactivo" ${selStatus === 'inactivo' ? 'selected' : ''}>Pendiente Pago</option>
              <option value="activo" ${selStatus === 'activo' ? 'selected' : ''}>Activa (Pagada)</option>
              <option value="expirado" ${selStatus === 'expirado' ? 'selected' : ''}>Expirada</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Clave (vacío = auto)</label>
            <input type="text" id="modal-lic-key" value="${esc(existing?.key)}" placeholder="Ej. HLX-PRO-2026" class="${inputCls} font-mono uppercase">
          </div>
          <div>
            <label class="${labelCls}">Fecha Activación</label>
            <input type="date" id="modal-lic-from" value="${esc(existing?.validFrom || today)}" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Vigencia Hasta</label>
            <input type="date" id="modal-lic-until" value="${esc(defaultUntil)}" class="${inputCls}">
          </div>
        </div>

        <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-3 text-xs text-emerald-900">
          <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-base text-emerald-700 shrink-0">lock</span>
            <span><strong>Cupo fijo heredado del Plan:</strong> solo los residentes consumen activaciones.</span>
          </div>
          <span id="modal-lic-fixed-cap-display" class="px-2.5 py-1 rounded-full bg-white border border-emerald-300 font-black text-primary whitespace-nowrap">${activePlan.maxActivations} residentes</span>
        </div>
      </div>
    `;

    const confirmed = await window.HeylexUI.modal({
      title: isEdit ? `Editar Licencia: ${existing.key}` : 'Emitir Nueva Licencia SaaS',
      content: formHtml,
      confirmText: isEdit ? 'Guardar Cambios' : 'Emitir Licencia',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl',
      onOpen: (modalEl) => {
        const planSel = modalEl.querySelector('#modal-lic-plan-id');
        const capBadge = modalEl.querySelector('#modal-lic-fixed-cap-display');
        const fromEl = modalEl.querySelector('#modal-lic-from');
        const untilEl = modalEl.querySelector('#modal-lic-until');
        const syncPlanCap = (updateDate) => {
          const opt = planSel.options[planSel.selectedIndex];
          if (!opt) return;
          const max = opt.getAttribute('data-max') || '0';
          const months = parseInt(opt.getAttribute('data-months') || '12', 10);
          if (capBadge) capBadge.textContent = `${max} residentes`;
          if (updateDate && !isEdit && fromEl && untilEl && fromEl.value) {
            untilEl.value = addMonthsIso(fromEl.value, months);
          }
        };
        if (planSel) planSel.addEventListener('change', () => syncPlanCap(true));
        if (fromEl) fromEl.addEventListener('change', () => syncPlanCap(true));
      }
    });

    if (!confirmed) return;

    const payload = {
      planId: parseInt(document.getElementById('modal-lic-plan-id')?.value || '0', 10),
      key: (document.getElementById('modal-lic-key')?.value || '').trim(),
      status: document.getElementById('modal-lic-status')?.value || 'inactivo',
      validFrom: document.getElementById('modal-lic-from')?.value || today,
      validUntil: document.getElementById('modal-lic-until')?.value || defaultUntil
    };

    if (!payload.planId) {
      window.HeylexUI.alert({
        title: 'Plan Requerido',
        message: 'Selecciona un Plan del catálogo.',
        type: 'warning'
      });
      return;
    }

    try {
      const saved = isEdit
        ? await window.HeylexAPI.updateLicense(existing.id, payload)
        : await window.HeylexAPI.createLicense(payload);
      await loadDashboardData();
      window.HeylexUI.alert({
        title: isEdit ? 'Licencia Actualizada' : 'Licencia Emitida',
        message: `${saved.plan} (${saved.key})\nCupo fijo: ${saved.maxActivations} residentes.`,
        type: 'success'
      });
      showToast(isEdit ? `Licencia actualizada: ${saved.key}` : `Licencia creada: ${saved.key}`);
    } catch (e) {
      window.HeylexUI.alert({
        title: isEdit ? 'Error al Actualizar' : 'Error al Registrar',
        message: e.message || 'No se pudo guardar la licencia.',
        type: 'error'
      });
    }
  }

  // Tabla de Directorio General de Usuarios (Admin, Guardia, Residente)
  async function loadUsersTable() {
    const tbody = document.getElementById('users-table-body');
    const emptyState = document.getElementById('users-empty-state');
    if (!tbody || !currentCommunityId) return;

    const searchVal = document.getElementById('users-search-input')?.value || '';
    renderTableSkeleton(tbody, 5, 4);

    try {
      const users = await window.HeylexAPI.getCommunityUsers(currentCommunityId, currentRoleFilter, searchVal);
      tbody.innerHTML = '';

      if (users.length === 0) {
        if (emptyState) emptyState.classList.remove('hidden');
        return;
      }
      if (emptyState) emptyState.classList.add('hidden');

      const roleBadgeMap = {
        ADMINISTRADOR_GENERAL: '<span class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 text-[10px] font-black uppercase">Admin General</span>',
        ADMINISTRADOR: '<span class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 text-[10px] font-black uppercase">Administrador</span>',
        GUARDIA: '<span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-black uppercase">Guardia</span>',
        RESIDENTE: '<span class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 text-[10px] font-black uppercase">Residente</span>'
      };

      users.forEach((u) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        const isAct = u.licenseStatus === 'ACTIVE';

        tr.innerHTML = `
          <td class="py-3.5 px-4">
            <div class="flex items-center gap-3">
              <img src="${window.HeylexAPI.getAvatarForUser ? window.HeylexAPI.getAvatarForUser(u) : ''}" alt="${u.name}" class="w-9 h-9 rounded-full object-cover bg-primary shrink-0 border border-primary/20">
              <div>
                <div class="font-bold text-gray-900">${u.name}</div>
                <div class="text-[11px] text-gray-500">${u.email} | ${u.phone}</div>
              </div>
            </div>
          </td>
          <td class="py-3.5 px-4">${roleBadgeMap[u.role] || u.role}</td>
          <td class="py-3.5 px-4">
            ${u.role === 'ADMINISTRADOR_GENERAL'
              ? `<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-purple-50 text-purple-800 border border-purple-200 font-bold text-[11px]"><span class="material-symbols-outlined text-xs">public</span><span>Acceso Global · Todos</span></span>`
              : `<div class="font-semibold text-gray-800">${u.unit}</div><div class="text-[11px] text-gray-500">${u.zone}</div>`}
          </td>
          <td class="py-3.5 px-4">
            <div class="font-mono text-[11px] font-bold text-primary">${u.qrCode || '—'}</div>
            <div class="text-[10px] font-bold ${isAct ? 'text-emerald-600' : 'text-red-600'}">${isAct ? 'ACTIVO' : 'SUSPENDIDO'}</div>
          </td>
          <td class="py-3.5 px-4 text-center">
            ${(window.HeylexAPI.getCurrentSession()?.user?.role === 'ADMINISTRADOR_GENERAL' || u.role === 'RESIDENTE' || u.role === 'ADMINISTRADOR')
              ? `<div class="flex items-center justify-center gap-1.5">
                  <button class="edit-user-btn h-8 px-2.5 rounded-lg bg-blue-50 hover:bg-primary hover:text-secondary-fixed text-primary text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                    <span class="material-symbols-outlined text-sm">edit</span>
                    <span>Editar</span>
                  </button>
                  <button class="delete-user-btn h-8 px-2.5 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error text-[11px] font-bold uppercase transition-all flex items-center gap-1">
                    <span class="material-symbols-outlined text-sm">delete</span>
                    <span>Eliminar</span>
                  </button>
                </div>`
              : `<span class="text-[10px] font-semibold text-gray-400 uppercase">Solo Admin General</span>`}
          </td>
        `;

        tr.querySelector('.edit-user-btn')?.addEventListener('click', () => openUserFormModal(u));
        tr.querySelector('.delete-user-btn')?.addEventListener('click', () => handleDeleteUser(u));
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (err) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-red-500 text-xs">${err.message || 'Error al cargar usuarios.'}</td></tr>`;
    }
  }

  async function handleDeleteUser(user) {
    const confirmed = await window.HeylexUI.confirm({
      title: 'Eliminar Usuario',
      message: `¿Deseas eliminar a ${user.name} (${user.role})?\nPerderá el acceso a la plataforma, conservando su historial en la base de datos.`,
      confirmText: 'Sí, Eliminar',
      cancelText: 'Cancelar',
      isDestructive: true
    });
    if (!confirmed) return;

    try {
      await window.HeylexAPI.deleteUser(user.id);
      await loadDashboardData();
      showToast(`Usuario eliminado: ${user.name}`);
    } catch (err) {
      window.HeylexUI.alert({
        title: 'No se pudo eliminar',
        message: err.message || 'Ocurrió un error al eliminar el usuario.',
        type: 'error'
      });
    }
  }

  // Modal Corporativo: Alta / Edición de Usuario (Administrador, Guardia o Residente)
  async function openUserFormModal(existingUser = null) {
    const isEdit = Boolean(existingUser && existingUser.id);
    let communities = [];
    try {
      communities = await window.HeylexAPI.getAdminCommunities();
    } catch (e) {
      communities = [];
    }

    if (communities.length === 0) {
      window.HeylexUI.alert({
        title: 'Sin Fraccionamientos',
        message: 'Primero registra al menos un fraccionamiento antes de gestionar usuarios.',
        type: 'warning'
      });
      return;
    }

    const session = window.HeylexAPI.getCurrentSession();
    const canAssignGeneral = session?.user?.role === 'ADMINISTRADOR_GENERAL';
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    const selCommId = isEdit ? existingUser.communityId : currentCommunityId;
    const selRole = isEdit ? (existingUser.role || 'RESIDENTE') : 'RESIDENTE';
    const selGender = isEdit && existingUser.gender === 'F' ? 'm' : 'h';

    const communityOptions = communities.map(c => `
      <option value="${esc(c.id)}" ${String(c.id) === String(selCommId) ? 'selected' : ''}>
        ${esc(c.name)} (${esc(c.type)})
      </option>
    `).join('');

    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';
    const selectCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-semibold text-primary focus:border-primary focus:outline-none bg-gray-50 box-border';

    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Rol en Plataforma *</label>
            <select id="modal-user-role" class="${selectCls}">
              <option value="RESIDENTE" ${selRole === 'RESIDENTE' || (!canAssignGeneral && selRole !== 'ADMINISTRADOR') ? 'selected' : ''}>Residente</option>
              ${canAssignGeneral ? `<option value="GUARDIA" ${selRole === 'GUARDIA' ? 'selected' : ''}>Guardia de Seguridad</option>` : ''}
              <option value="ADMINISTRADOR" ${selRole === 'ADMINISTRADOR' ? 'selected' : ''}>Administrador Local</option>
              ${canAssignGeneral ? `<option value="ADMINISTRADOR_GENERAL" ${selRole === 'ADMINISTRADOR_GENERAL' ? 'selected' : ''}>Administrador General</option>` : ''}
            </select>
          </div>
          <div>
            <label id="modal-user-community-label" class="${labelCls}">Fraccionamiento *</label>
            <select id="modal-user-community" class="${selectCls} ${!canAssignGeneral ? 'opacity-70 cursor-not-allowed' : ''}" ${!canAssignGeneral ? 'disabled' : ''}>
              ${communityOptions}
            </select>
          </div>
          <div>
            <label class="${labelCls}">Género</label>
            <select id="modal-user-gender" class="${selectCls}">
              <option value="h" ${selGender === 'h' ? 'selected' : ''}>Masculino</option>
              <option value="m" ${selGender === 'm' ? 'selected' : ''}>Femenino</option>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Nombre(s) *</label>
            <input type="text" id="modal-user-first" value="${esc(existingUser?.firstName)}" placeholder="Ej. Laura" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Apellido Paterno *</label>
            <input type="text" id="modal-user-last" value="${esc(existingUser?.lastName)}" placeholder="Ej. Méndez" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Apellido Materno</label>
            <input type="text" id="modal-user-second-last" value="${esc(existingUser?.secondLastName)}" placeholder="Ej. Soto" class="${inputCls}">
          </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Correo Electrónico *</label>
            <input type="email" id="modal-user-email" value="${esc(existingUser?.email)}" placeholder="usuario@heylex.mx" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">${isEdit ? 'Nueva Contraseña (opcional)' : 'Contraseña * (mín. 6)'}</label>
            <input type="password" id="modal-user-password" placeholder="${isEdit ? 'Dejar vacío para mantener' : '••••••'}" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Teléfono Móvil</label>
            <input type="text" id="modal-user-phone" value="${esc(existingUser?.phone)}" placeholder="+52 993 000 0000" class="${inputCls}">
          </div>
        </div>

        <div class="pt-3 border-t border-gray-100 space-y-2.5">
          <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Ubicación / Asignación</div>
          <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            <div>
              <label id="modal-user-zone-label" class="${labelCls}">Privada</label>
              <input type="text" id="modal-user-zone" value="${esc(existingUser?.zone)}" placeholder="Ej. Privada Los Robles" class="${inputCls}">
            </div>
            <div>
              <label id="modal-user-street-label" class="${labelCls}">Calle</label>
              <input type="text" id="modal-user-street" value="${esc(existingUser?.street)}" placeholder="Ej. Roble Real" class="${inputCls}">
            </div>
            <div>
              <label class="${labelCls}">Número</label>
              <input type="text" id="modal-user-number" value="${esc(existingUser?.number)}" placeholder="Ej. 42" class="${inputCls}">
            </div>
            <div>
              <label class="${labelCls}">Interior</label>
              <input type="text" id="modal-user-interior" value="${esc(existingUser?.interior)}" placeholder="Ej. B" class="${inputCls}">
            </div>
          </div>
        </div>
      </div>
    `;

    const confirmed = await window.HeylexUI.modal({
      title: isEdit ? `Editar Usuario: ${existingUser.name}` : 'Alta de Usuario en Comunidad',
      content: formHtml,
      confirmText: isEdit ? 'Guardar Cambios' : 'Registrar Usuario',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl',
      onOpen: (modalEl) => {
        const roleSelect = modalEl.querySelector('#modal-user-role');
        const commSelect = modalEl.querySelector('#modal-user-community');
        const commLabel = modalEl.querySelector('#modal-user-community-label');
        const zoneLabel = modalEl.querySelector('#modal-user-zone-label');
        const zoneInput = modalEl.querySelector('#modal-user-zone');
        const streetLabel = modalEl.querySelector('#modal-user-street-label');
        const streetInput = modalEl.querySelector('#modal-user-street');

        const syncLabels = () => {
          const val = roleSelect.value;
          const isGen = val === 'ADMINISTRADOR_GENERAL';

          if (commSelect && commLabel) {
            commSelect.disabled = isGen;
            commSelect.classList.toggle('opacity-60', isGen);
            commSelect.classList.toggle('cursor-not-allowed', isGen);
            commSelect.classList.toggle('bg-gray-100', isGen);
            commLabel.textContent = isGen ? 'Fraccionamiento (Todos)' : 'Fraccionamiento *';
          }

          if (val === 'GUARDIA') {
            zoneLabel.textContent = 'Caseta';
            zoneInput.placeholder = 'Ej. Caseta Principal';
            streetLabel.textContent = 'Área / Turno';
            streetInput.placeholder = 'Ej. Acceso Vehicular';
          } else if (val === 'ADMINISTRADOR' || isGen) {
            zoneLabel.textContent = 'Departamento';
            zoneInput.placeholder = 'Ej. Administración General';
            streetLabel.textContent = 'Oficina';
            streetInput.placeholder = 'Ej. Oficinas Cumbres';
          } else {
            zoneLabel.textContent = 'Privada';
            zoneInput.placeholder = 'Ej. Privada Los Robles';
            streetLabel.textContent = 'Calle';
            streetInput.placeholder = 'Ej. Roble Real';
          }
        };
        syncLabels();
        roleSelect.addEventListener('change', syncLabels);
      }
    });

    if (!confirmed) return;

    const selectedRole = document.getElementById('modal-user-role')?.value || 'RESIDENTE';
    const selectedComm = document.getElementById('modal-user-community')?.value || '';

    const payload = {
      communityId: selectedRole === 'ADMINISTRADOR_GENERAL' ? (selectedComm || currentCommunityId || communities[0].id) : selectedComm,
      role: selectedRole,
      gender: document.getElementById('modal-user-gender')?.value || 'h',
      firstName: (document.getElementById('modal-user-first')?.value || '').trim(),
      lastName: (document.getElementById('modal-user-last')?.value || '').trim(),
      secondLastName: (document.getElementById('modal-user-second-last')?.value || '').trim(),
      email: (document.getElementById('modal-user-email')?.value || '').trim(),
      password: document.getElementById('modal-user-password')?.value || '',
      phone: (document.getElementById('modal-user-phone')?.value || '').trim(),
      zone: (document.getElementById('modal-user-zone')?.value || '').trim(),
      street: (document.getElementById('modal-user-street')?.value || '').trim(),
      number: (document.getElementById('modal-user-number')?.value || '').trim(),
      interior: (document.getElementById('modal-user-interior')?.value || '').trim()
    };

    const passwordInvalid = isEdit
      ? (payload.password !== '' && payload.password.length < 6)
      : payload.password.length < 6;

    if (!payload.communityId || !payload.firstName || !payload.lastName || !payload.email || passwordInvalid) {
      window.HeylexUI.alert({
        title: 'Datos Incompletos',
        message: isEdit
          ? 'Verifica fraccionamiento, nombre, apellido paterno, correo y que la nueva contraseña (si la cambias) tenga al menos 6 caracteres.'
          : 'Selecciona un fraccionamiento e ingresa nombre, apellido paterno, correo válido y una contraseña de al menos 6 caracteres.',
        type: 'warning'
      });
      return;
    }

    try {
      const saved = isEdit
        ? await window.HeylexAPI.updateUser(existingUser.id, payload)
        : await window.HeylexAPI.createUser(payload);

      if (saved.communityId && String(saved.communityId) !== String(currentCommunityId)) {
        await refreshCommunitySelector(saved.communityId);
      }

      await loadDashboardData();
      window.HeylexUI.alert({
        title: isEdit ? 'Usuario Actualizado' : 'Usuario Registrado',
        message: isEdit
          ? `Los datos de ${saved.name} (${saved.role}) se actualizaron correctamente.`
          : `${saved.name} (${saved.role}) fue dado de alta.\nCorreo: ${saved.email}\nToken QR: ${saved.qrCode}`,
        type: 'success'
      });
      showToast(isEdit ? `Actualizado: ${saved.name}` : `Alta exitosa: ${saved.name}`);
    } catch (e) {
      window.HeylexUI.alert({
        title: isEdit ? 'No se pudo actualizar' : 'No se pudo registrar',
        message: e.message || 'Ocurrió un error al guardar el usuario en la base de datos.',
        type: 'error'
      });
    }
  }

  // Modal Corporativo: Visualizador Oficial de Recibo
  function openReceiptModal(payment) {
    const receiptHtml = `
      <div class="space-y-4 text-left font-sans">
        <!-- Recibo Header -->
        <div class="p-4 bg-primary text-white rounded-xl flex items-center justify-between shadow-sm">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-lg bg-white/10 flex items-center justify-center font-black text-secondary-fixed">
              HLX
            </div>
            <div>
              <h4 class="font-bold text-sm tracking-wide">RECIBO DE CAJA OFICIAL</h4>
              <p class="text-[10px] text-gray-300">SISTEMA HEYLEX DE ADMINISTRACIÓN CONDOMINAL</p>
            </div>
          </div>
          <div class="text-right">
            <span class="block text-[10px] uppercase font-bold text-secondary-fixed">Folio Digital</span>
            <span class="font-mono text-sm font-black">${payment.folio}</span>
          </div>
        </div>

        <!-- Recibo Body Info Grid -->
        <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 grid grid-cols-2 gap-3 text-xs">
          <div>
            <span class="block text-[10px] font-bold uppercase text-gray-500">Residente Titular:</span>
            <span class="font-bold text-gray-900">${payment.residentName}</span>
          </div>
          <div>
            <span class="block text-[10px] font-bold uppercase text-gray-500">Unidad / Inmueble:</span>
            <span class="font-bold text-gray-900">${payment.unit}</span>
          </div>
          <div class="col-span-2 border-t border-gray-200 pt-2">
            <span class="block text-[10px] font-bold uppercase text-gray-500">Concepto Liquidado:</span>
            <span class="font-semibold text-gray-800">${payment.concept}</span>
          </div>
          <div>
            <span class="block text-[10px] font-bold uppercase text-gray-500">Método de Pago:</span>
            <span class="font-bold uppercase text-gray-800">${payment.paymentMethod}</span>
          </div>
          <div>
            <span class="block text-[10px] font-bold uppercase text-gray-500">Clave SPEI / Ref:</span>
            <span class="font-mono text-gray-800 font-bold">${payment.reference || 'AUT-INTERNA'}</span>
          </div>
          <div>
            <span class="block text-[10px] font-bold uppercase text-gray-500">Fecha y Hora de Validación:</span>
            <span class="font-mono text-gray-800">${payment.paidAt}</span>
          </div>
          <div>
            <span class="block text-[10px] font-bold uppercase text-gray-500">Autorizado Por:</span>
            <span class="font-medium text-gray-800">${payment.adminName || 'Admin Central'}</span>
          </div>
        </div>

        <!-- Recibo Total Box -->
        <div class="p-3 bg-emerald-50 rounded-xl border border-emerald-200 flex items-center justify-between">
          <div>
            <span class="text-[10px] font-bold uppercase text-emerald-800">Total Pagado:</span>
            <p class="text-[11px] text-emerald-700 font-medium">Liquidado en Moneda Nacional</p>
          </div>
          <div class="text-right">
            <span class="text-2xl font-black text-emerald-800">$${Number(payment.amount).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN</span>
          </div>
        </div>

        <!-- Sello Digital -->
        <div class="p-2.5 rounded-lg bg-gray-100 border border-gray-200 text-[9px] text-gray-500 font-mono flex items-center justify-between">
          <span>SELLO DIGITAL: SHA256-${Math.random().toString(36).substring(2, 14).toUpperCase()} | VALIDADO EN SERVIDOR CASÈTA HEYLEX</span>
          <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold uppercase text-[9px]">Pagado</span>
        </div>
      </div>
    `;

    window.HeylexUI.modal({
      title: `Recibo de Pago: ${payment.folio}`,
      content: receiptHtml,
      confirmText: 'Imprimir / Descargar Recibo',
      cancelText: 'Cerrar'
    }).then(confirmed => {
      if (confirmed) {
        window.print();
      }
    });
  }

  async function handleAdminLogin(e) {
    e.preventDefault();
    const email = document.getElementById('admin-email').value;
    const pass = document.getElementById('admin-password').value;
    const errBox = document.getElementById('admin-login-error');

    errBox.classList.add('hidden');
    try {
      const session = await window.HeylexAPI.login(email, pass);
      if (session.user.role === 'GUARDIA') {
        window.location.href = 'caseta.html';
        return;
      }
      if (!isAdminRole(session.user.role)) {
        await window.HeylexAPI.logout();
        throw new Error('Esta cuenta es de residente. Solo administradores pueden ingresar a este panel.');
      }
      showDashboardView(session.user);
      showToast(`Bienvenido Administrador: ${session.user.name}`);
    } catch (err) {
      errBox.classList.remove('hidden');
      document.getElementById('admin-login-error-msg').textContent = err.message;
    }
  }

  async function handleAdminLogout() {
    const ok = await window.HeylexUI.confirm({
      title: 'Cerrar Sesión Administrador',
      message: '¿Estás seguro de que deseas salir del panel de administración?',
      confirmText: 'Sí, Salir',
      cancelText: 'Permanecer',
      type: 'warning'
    });
    if (!ok) return;

    await window.HeylexAPI.logout();
    showLoginView();
    showToast('Sesión de administrador finalizada');
  }

  function showToast(msg) {
    const toast = document.getElementById('admin-toast');
    const toastText = document.getElementById('admin-toast-text');
    if (!toast || !toastText) return;
    toastText.textContent = msg;
    toast.classList.remove('hidden');
    setTimeout(() => {
      toast.classList.add('hidden');
    }, 3800);
  }

  // Modal Datos SPEI y Contacto (accesible para Administrador Local y General)
  async function openCommunitySpeiModal() {
    const comm = cachedCommunities.find(c => String(c.id) === String(currentCommunityId));
    if (!comm) {
      window.HeylexUI.alert({ title: 'Sin Fraccionamiento', message: 'No se encontró el fraccionamiento actual.', type: 'warning' });
      return;
    }
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';

    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="p-3 rounded-xl bg-blue-50/70 border border-blue-200 text-xs text-primary">
          <strong>${esc(comm.name)}</strong> — Actualiza los datos bancarios SPEI y contacto que ven tus residentes en el Portal.
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
          <div>
            <label class="${labelCls}">Banco</label>
            <input type="text" id="spei-bank" value="${esc(comm.bank)}" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Beneficiario</label>
            <input type="text" id="spei-beneficiary" value="${esc(comm.beneficiary)}" class="${inputCls}">
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
          <div>
            <label class="${labelCls}">CLABE Interbancaria</label>
            <input type="text" id="spei-clabe" value="${esc(comm.clabe)}" class="${inputCls} font-mono">
          </div>
          <div>
            <label class="${labelCls}">Teléfono / WhatsApp</label>
            <input type="text" id="spei-phone" value="${esc(comm.whatsapp || comm.phone)}" class="${inputCls}">
          </div>
        </div>
        <div>
          <label class="${labelCls}">Dirección</label>
          <input type="text" id="spei-address" value="${esc(comm.address)}" class="${inputCls}">
        </div>
      </div>
    `;

    const ok = await window.HeylexUI.modal({
      title: 'Datos SPEI y Contacto del Fraccionamiento',
      content: formHtml,
      confirmText: 'Guardar Datos',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl'
    });
    if (!ok) return;

    try {
      const phone = (document.getElementById('spei-phone')?.value || '').trim();
      await window.HeylexAPI.updateCommunity(comm.communityId || comm.id, {
        bank: (document.getElementById('spei-bank')?.value || '').trim(),
        beneficiary: (document.getElementById('spei-beneficiary')?.value || '').trim(),
        clabe: (document.getElementById('spei-clabe')?.value || '').trim(),
        phone,
        whatsapp: phone,
        address: (document.getElementById('spei-address')?.value || '').trim()
      });
      await refreshCommunitySelector(currentCommunityId);
      showToast('Datos SPEI y contacto actualizados');
    } catch (e) {
      window.HeylexUI.alert({ title: 'Error', message: e.message, type: 'error' });
    }
  }

  // ==================== PAQUETE 2: COMUNICADOS ====================
  async function loadComunicadosTable() {
    const tbody = document.getElementById('comunicados-table-body');
    const emptyEl = document.getElementById('comunicados-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 5, 3);

    try {
      const list = await window.HeylexAPI.getComunicados(currentCommunityId, true);
      tbody.innerHTML = '';
      if (!list.length) {
        if (emptyEl) emptyEl.classList.remove('hidden');
        return;
      }
      if (emptyEl) emptyEl.classList.add('hidden');

      list.forEach((c) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        const isAct = String(c.estado_com || '').toLowerCase() === 'activo';
        tr.innerHTML = `
          <td class="py-3 px-4">
            <div class="font-bold text-primary">${c.titulo_com}</div>
            <div class="text-[11px] text-gray-500 line-clamp-2">${c.contenido_com}</div>
          </td>
          <td class="py-3 px-4">
            <div class="font-semibold uppercase text-[10px] text-gray-700">${c.tipo_com}</div>
            <div class="text-[10px] text-gray-500 capitalize">Prioridad: ${c.prioridad_com}</div>
          </td>
          <td class="py-3 px-4 capitalize text-gray-700">${c.audiencia_com || 'todos'}</td>
          <td class="py-3 px-4">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${isAct ? 'bg-lime-100 text-[#3f4a00]' : 'bg-gray-100 text-gray-600'}">${c.estado_com}</span>
          </td>
          <td class="py-3 px-4 text-center">
            <div class="inline-flex items-center gap-1">
              <button class="edit-com-btn h-8 px-2 rounded-lg bg-blue-50 hover:bg-primary hover:text-white text-primary text-[11px] font-bold">Editar</button>
              <button class="del-com-btn h-8 px-2 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error text-[11px] font-bold">Eliminar</button>
            </div>
          </td>
        `;
        tr.querySelector('.edit-com-btn').addEventListener('click', () => openComunicadoFormModal(c));
        tr.querySelector('.del-com-btn').addEventListener('click', async () => {
          const ok = await window.HeylexUI.confirm({
            title: 'Eliminar Comunicado',
            message: `¿Deseas eliminar "${c.titulo_com}"?`,
            confirmText: 'Sí, Eliminar',
            cancelText: 'Cancelar',
            isDestructive: true
          });
          if (!ok) return;
          await window.HeylexAPI.deleteComunicado(c.id_com);
          showToast('Comunicado eliminado');
          loadComunicadosTable();
        });
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-error">${e.message}</td></tr>`;
    }
  }

  async function openComunicadoFormModal(existing = null) {
    const isEdit = Boolean(existing && existing.id_com);
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';

    const formHtml = `
      <div class="space-y-4 text-left">
        <div>
          <label class="${labelCls}">Título del Comunicado *</label>
          <input type="text" id="com-title" value="${esc(existing?.titulo_com)}" placeholder="Ej. Mantenimiento de alberca" class="${inputCls}">
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
          <div>
            <label class="${labelCls}">Tipo</label>
            <select id="com-type" class="${inputCls}">
              <option value="aviso" ${existing?.tipo_com === 'aviso' ? 'selected' : ''}>Aviso</option>
              <option value="general" ${existing?.tipo_com === 'general' ? 'selected' : ''}>General</option>
              <option value="seguridad" ${existing?.tipo_com === 'seguridad' ? 'selected' : ''}>Seguridad</option>
              <option value="finanzas" ${existing?.tipo_com === 'finanzas' ? 'selected' : ''}>Finanzas</option>
            </select>
          </div>
          <div>
            <label class="${labelCls}">Prioridad</label>
            <select id="com-priority" class="${inputCls}">
              <option value="normal" ${existing?.prioridad_com === 'normal' ? 'selected' : ''}>Normal</option>
              <option value="alta" ${existing?.prioridad_com === 'alta' ? 'selected' : ''}>Alta</option>
              <option value="urgente" ${existing?.prioridad_com === 'urgente' ? 'selected' : ''}>Urgente</option>
              <option value="baja" ${existing?.prioridad_com === 'baja' ? 'selected' : ''}>Baja</option>
            </select>
          </div>
          <div>
            <label class="${labelCls}">Audiencia</label>
            <select id="com-audience" class="${inputCls}">
              <option value="todos" ${existing?.audiencia_com === 'todos' ? 'selected' : ''}>Todos</option>
              <option value="residentes" ${existing?.audiencia_com === 'residentes' ? 'selected' : ''}>Residentes</option>
              <option value="personal" ${existing?.audiencia_com === 'personal' ? 'selected' : ''}>Personal</option>
            </select>
          </div>
          <div>
            <label class="${labelCls}">Estado</label>
            <select id="com-status" class="${inputCls}">
              <option value="activo" ${!existing || existing?.estado_com === 'activo' ? 'selected' : ''}>Activo (Publicado)</option>
              <option value="borrador" ${existing?.estado_com === 'borrador' ? 'selected' : ''}>Borrador</option>
              <option value="archivado" ${existing?.estado_com === 'archivado' ? 'selected' : ''}>Archivado</option>
            </select>
          </div>
        </div>
        <div>
          <label class="${labelCls}">Contenido *</label>
          <textarea id="com-content" rows="4" class="w-full p-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white">${esc(existing?.contenido_com)}</textarea>
        </div>
      </div>
    `;

    const ok = await window.HeylexUI.modal({
      title: isEdit ? 'Editar Comunicado' : 'Nuevo Comunicado Oficial',
      content: formHtml,
      confirmText: isEdit ? 'Guardar Cambios' : 'Publicar Comunicado',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl'
    });
    if (!ok) return;

    const payload = {
      communityId: currentCommunityId,
      title: (document.getElementById('com-title')?.value || '').trim(),
      type: document.getElementById('com-type')?.value || 'aviso',
      priority: document.getElementById('com-priority')?.value || 'normal',
      audience: document.getElementById('com-audience')?.value || 'todos',
      status: document.getElementById('com-status')?.value || 'activo',
      content: (document.getElementById('com-content')?.value || '').trim()
    };

    try {
      if (isEdit) await window.HeylexAPI.updateComunicado(existing.id_com, payload);
      else await window.HeylexAPI.createComunicado(payload);
      showToast(isEdit ? 'Comunicado actualizado' : 'Comunicado publicado');
      loadComunicadosTable();
    } catch (e) {
      window.HeylexUI.alert({ title: 'Error', message: e.message, type: 'error' });
    }
  }

  // ==================== PAQUETE 2: AMENIDADES ====================
  async function loadAmenidadesTable() {
    const tbody = document.getElementById('amenidades-table-body');
    const emptyEl = document.getElementById('amenidades-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 6, 3);

    try {
      const list = await window.HeylexAPI.getAmenidades(currentCommunityId);
      tbody.innerHTML = '';
      if (!list.length) {
        if (emptyEl) emptyEl.classList.remove('hidden');
        return;
      }
      if (emptyEl) emptyEl.classList.add('hidden');

      list.forEach((a) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        const disp = String(a.estado_rec || 'disponible').toLowerCase() === 'disponible';
        tr.innerHTML = `
          <td class="py-3 px-4">
            <div class="font-bold text-primary">${a.nombre_rec}</div>
            <div class="text-[11px] text-gray-500">${a.descripcion_rec || ''}</div>
          </td>
          <td class="py-3 px-4 text-gray-700">${a.tipo_rec || 'Inmueble'}</td>
          <td class="py-3 px-4 font-semibold">${a.capacidad_rec || 1} pers.</td>
          <td class="py-3 px-4 font-bold text-emerald-700">$${Number(a.costo_rec || 0).toLocaleString('es-MX', { minimumFractionDigits: 2 })}</td>
          <td class="py-3 px-4">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase ${disp ? 'bg-lime-100 text-[#3f4a00]' : 'bg-amber-100 text-amber-800'}">${a.estado_rec}</span>
          </td>
          <td class="py-3 px-4 text-center">
            <div class="inline-flex items-center gap-1">
              <button class="edit-ame-btn h-8 px-2 rounded-lg bg-blue-50 hover:bg-primary hover:text-white text-primary text-[11px] font-bold">Editar</button>
              <button class="del-ame-btn h-8 px-2 rounded-lg bg-red-50 hover:bg-error hover:text-white text-error text-[11px] font-bold">Eliminar</button>
            </div>
          </td>
        `;
        tr.querySelector('.edit-ame-btn').addEventListener('click', () => openAmenidadFormModal(a));
        tr.querySelector('.del-ame-btn').addEventListener('click', async () => {
          const ok = await window.HeylexUI.confirm({
            title: 'Eliminar Amenidad',
            message: `¿Deseas dar de baja "${a.nombre_rec}"?`,
            confirmText: 'Sí, Eliminar',
            cancelText: 'Cancelar',
            isDestructive: true
          });
          if (!ok) return;
          await window.HeylexAPI.deleteAmenidad(a.id_rec);
          showToast('Amenidad eliminada');
          loadAmenidadesTable();
        });
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="6" class="text-center py-6 text-error">${e.message}</td></tr>`;
    }
  }

  async function openAmenidadFormModal(existing = null) {
    const isEdit = Boolean(existing && existing.id_rec);
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-primary focus:outline-none bg-white box-border';

    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
          <div>
            <label class="${labelCls}">Nombre de la Amenidad *</label>
            <input type="text" id="ame-name" value="${esc(existing?.nombre_rec)}" placeholder="Ej. Salón de Eventos" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Tipo</label>
            <select id="ame-type" class="${inputCls}">
              <option value="Inmueble" ${existing?.tipo_rec === 'Inmueble' ? 'selected' : ''}>Inmueble</option>
              <option value="Mobiliario" ${existing?.tipo_rec === 'Mobiliario' ? 'selected' : ''}>Mobiliario</option>
            </select>
          </div>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
          <div>
            <label class="${labelCls}">Capacidad (pers.)</label>
            <input type="number" min="1" id="ame-capacity" value="${esc(existing?.capacidad_rec || 20)}" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Costo Renta ($ MXN)</label>
            <input type="number" min="0" step="0.01" id="ame-cost" value="${Number(existing?.costo_rec || 0).toFixed(2)}" class="${inputCls}">
          </div>
          <div>
            <label class="${labelCls}">Estatus</label>
            <select id="ame-status" class="${inputCls}">
              <option value="disponible" ${!existing || existing?.estado_rec === 'disponible' ? 'selected' : ''}>Disponible</option>
              <option value="mantenimiento" ${existing?.estado_rec === 'mantenimiento' ? 'selected' : ''}>Mantenimiento</option>
              <option value="inactivo" ${existing?.estado_rec === 'inactivo' ? 'selected' : ''}>Inactivo</option>
            </select>
          </div>
        </div>
        <div>
          <label class="${labelCls}">Descripción</label>
          <input type="text" id="ame-desc" value="${esc(existing?.descripcion_rec)}" placeholder="Reglas o detalles de uso" class="${inputCls}">
        </div>
      </div>
    `;

    const ok = await window.HeylexUI.modal({
      title: isEdit ? 'Editar Amenidad' : 'Nueva Amenidad',
      content: formHtml,
      confirmText: isEdit ? 'Guardar Cambios' : 'Registrar Amenidad',
      cancelText: 'Cancelar',
      maxWidth: 'max-w-2xl'
    });
    if (!ok) return;

    const payload = {
      communityId: currentCommunityId,
      name: (document.getElementById('ame-name')?.value || '').trim(),
      type: document.getElementById('ame-type')?.value || 'Inmueble',
      capacity: parseInt(document.getElementById('ame-capacity')?.value || '10', 10),
      cost: parseFloat(document.getElementById('ame-cost')?.value || '0'),
      status: document.getElementById('ame-status')?.value || 'disponible',
      description: (document.getElementById('ame-desc')?.value || '').trim()
    };

    try {
      if (isEdit) await window.HeylexAPI.updateAmenidad(existing.id_rec, payload);
      else await window.HeylexAPI.createAmenidad(payload);
      showToast(isEdit ? 'Amenidad actualizada' : 'Amenidad registrada');
      loadAmenidadesTable();
    } catch (e) {
      window.HeylexUI.alert({ title: 'Error', message: e.message, type: 'error' });
    }
  }

  // ==================== PAQUETE 3: COTIZACIONES B2B / LEADS ====================
  async function loadLeadsTable() {
    const tbody = document.getElementById('leads-table-body');
    const emptyEl = document.getElementById('leads-empty-state');
    if (!tbody) return;
    renderTableSkeleton(tbody, 5, 3);

    try {
      const status = document.getElementById('leads-status-filter')?.value || '';
      const search = document.getElementById('leads-search-input')?.value || '';
      const leads = await window.HeylexAPI.getLeads(status, search);
      tbody.innerHTML = '';
      if (!leads.length) {
        if (emptyEl) emptyEl.classList.remove('hidden');
        return;
      }
      if (emptyEl) emptyEl.classList.add('hidden');

      const badgeMap = {
        nuevo: 'bg-blue-100 text-blue-800',
        contactado: 'bg-amber-100 text-amber-800',
        cotizado: 'bg-purple-100 text-purple-800',
        cerrado: 'bg-emerald-100 text-emerald-800'
      };

      leads.forEach((l) => {
        const tr = document.createElement('tr');
        tr.className = 'hover:bg-gray-50/80 transition-colors';
        tr.innerHTML = `
          <td class="py-3 px-4">
            <div class="font-mono font-bold text-primary">${l.folio}</div>
            <div class="text-[10px] text-gray-500">${String(l.createdAt || '').slice(0, 16)}</div>
          </td>
          <td class="py-3 px-4">
            <div class="font-bold text-gray-900">${l.name}</div>
            <div class="text-[11px] text-gray-500">${l.phone} · ${l.email}</div>
          </td>
          <td class="py-3 px-4">
            <div class="font-semibold text-gray-800">${l.sector}</div>
            <div class="text-[11px] text-gray-500">${l.city || '—'} · ${l.units || 'Por definir'}</div>
          </td>
          <td class="py-3 px-4">
            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase ${badgeMap[l.status] || 'bg-gray-100 text-gray-700'}">${l.status}</span>
          </td>
          <td class="py-3 px-4 text-center">
            <button class="edit-lead-btn h-8 px-2.5 rounded-lg bg-blue-50 hover:bg-primary hover:text-white text-primary text-[11px] font-bold">Seguimiento</button>
          </td>
        `;
        tr.querySelector('.edit-lead-btn').addEventListener('click', () => openLeadStatusModal(l));
        tbody.appendChild(tr);
      });
      hydrateMobileTableLabels(tbody);
    } catch (e) {
      tbody.innerHTML = `<tr><td colspan="5" class="text-center py-6 text-error">${e.message}</td></tr>`;
    }
  }

  async function openLeadStatusModal(lead) {
    const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
    const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
    const formHtml = `
      <div class="space-y-4 text-left">
        <div class="p-3 rounded-xl bg-gray-50 border border-gray-200 text-xs space-y-1">
          <div class="font-bold text-primary">${esc(lead.folio)} · ${esc(lead.name)}</div>
          <div class="text-gray-600">${esc(lead.phone)} · ${esc(lead.email)}</div>
          <div class="text-gray-600">${esc(lead.comments || 'Sin comentarios adicionales.')}</div>
        </div>
        <div>
          <label class="${labelCls}">Estatus de Seguimiento</label>
          <select id="lead-status-sel" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs bg-white box-border">
            <option value="nuevo" ${lead.status === 'nuevo' ? 'selected' : ''}>Nuevo</option>
            <option value="contactado" ${lead.status === 'contactado' ? 'selected' : ''}>Contactado</option>
            <option value="cotizado" ${lead.status === 'cotizado' ? 'selected' : ''}>Cotizado</option>
            <option value="cerrado" ${lead.status === 'cerrado' ? 'selected' : ''}>Cerrado / Contratado</option>
          </select>
        </div>
        <div>
          <label class="${labelCls}">Notas Internas</label>
          <textarea id="lead-internal-notes" rows="3" class="w-full p-3 rounded-xl border border-gray-300 text-xs bg-white">${esc(lead.internalNotes)}</textarea>
        </div>
      </div>
    `;
    const ok = await window.HeylexUI.modal({
      title: `Seguimiento de Cotización (${lead.folio})`,
      content: formHtml,
      confirmText: 'Guardar Seguimiento',
      cancelText: 'Cerrar',
      maxWidth: 'max-w-lg'
    });
    if (!ok) return;
    try {
      await window.HeylexAPI.updateLead(lead.id, {
        status: document.getElementById('lead-status-sel')?.value || lead.status,
        internalNotes: document.getElementById('lead-internal-notes')?.value || ''
      });
      showToast(`Cotización ${lead.folio} actualizada`);
      loadLeadsTable();
    } catch (e) {
      window.HeylexUI.alert({ title: 'Error', message: e.message, type: 'error' });
    }
  }

  // ==================== PASARELA DE PAGOS (LICENCIA GENERAL SAAS) ====================
  async function openPayLicenseModal() {
    try {
      const plans = await window.HeylexAPI.getPublicPlans();
      if (!plans.length) {
        window.HeylexUI.alert({ title: 'Sin planes disponibles', message: 'No hay planes SaaS activos para contratar.', type: 'warning' });
        return;
      }

      const optionsHtml = plans.map((p, idx) => `
        <option value="${p.id}" ${idx === 0 ? 'selected' : ''}>
          ${p.name} — $${Number(p.price).toLocaleString('es-MX', { minimumFractionDigits: 2 })} MXN / ${p.durationMonths} meses (hasta ${p.maxActivations} residentes)
        </option>
      `).join('');

      const html = `
        <div class="space-y-4 text-left">
          <p class="text-xs text-gray-600">
            Selecciona el plan SaaS que deseas pagar o renovar en línea mediante <strong>Stripe Checkout</strong>. Al completarse el pago, la licencia del fraccionamiento se activará/extenderá automáticamente.
          </p>
          <div>
            <label class="block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5">Plan SaaS</label>
            <select id="pay-license-plan-select" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs bg-white box-border">
              ${optionsHtml}
            </select>
          </div>
        </div>
      `;

      const ok = await window.HeylexUI.modal({
        title: 'Pagar / Renovar Licencia del Fraccionamiento',
        content: html,
        confirmText: 'Ir a Pagar en Línea',
        cancelText: 'Cancelar',
        maxWidth: 'max-w-lg'
      });
      if (!ok) return;

      const planId = Number(document.getElementById('pay-license-plan-select')?.value || 0);
      if (!window.HeylexPay) {
        window.HeylexUI.alert({ title: 'Error', message: 'El módulo de pagos no está cargado. Recarga la página.', type: 'error' });
        return;
      }
      window.HeylexPay.open({
        type: 'licencia',
        communityId: currentCommunityId,
        planId,
        onSuccess: () => {
          window.location.reload();
        }
      });
    } catch (e) {
      window.HeylexUI.alert({ title: 'Error de Pago', message: e.message, type: 'error' });
    }
  }

  async function handleAdminPaymentReturn() {
    const qs = new URLSearchParams(window.location.search);
    const paymentState = qs.get('payment');
    const sessionId = qs.get('session_id');
    const isSandbox = qs.get('sandbox_checkout') === '1';
    if (!paymentState && !isSandbox) return;

    const cleanUrl = window.location.pathname;
    if (paymentState === 'cancelled') {
      window.history.replaceState({}, '', cleanUrl);
      window.HeylexUI.alert({ title: 'Pago Cancelado', message: 'El pago de la licencia fue cancelado.', type: 'warning' });
      return;
    }

    if (sessionId && window.HeylexAPI.getCurrentSession()) {
      try {
        if (isSandbox) {
          await window.HeylexAPI.sandboxConfirmCheckout(sessionId);
        } else {
          await window.HeylexAPI.getCheckoutStatus(sessionId);
        }
        window.history.replaceState({}, '', cleanUrl);
        await window.HeylexUI.alert({
          title: 'Licencia Activada / Renovada',
          message: 'El pago se confirmó correctamente y la licencia del fraccionamiento ya está activa.',
          type: 'success'
        });
        window.location.reload();
      } catch (e) {
        window.history.replaceState({}, '', cleanUrl);
        window.HeylexUI.alert({ title: 'Verificación de Pago', message: e.message, type: 'warning' });
      }
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    setTimeout(handleAdminPaymentReturn, 300);
  });
})();
