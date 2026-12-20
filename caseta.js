/**
 * HEYLEX Caseta - Módulo Operativo de Control de Acceso y Seguridad
 * Gestiona verificación de credenciales QR, apertura de pluma,
 * registro de paquetería, búsqueda de visitas y bitácora forense.
 */

(function () {
  'use strict';

  // State
  let currentCommunityId = 'com_001';
  let currentSession = null;
  let currentVerification = null;
  let audioContext = null;
  let soundEnabled = localStorage.getItem('heylex_caseta_sound_enabled') !== 'false';
  let cameraStream = null;

  // DOM Elements
  const el = {
    clock: document.getElementById('live-clock'),
    date: document.getElementById('live-date'),
    soundBtn: document.getElementById('btn-toggle-sound'),
    soundIcon: document.getElementById('sound-icon'),
    selectCommunity: document.getElementById('select-community'),
    guardAvatar: document.getElementById('guard-avatar'),
    guardName: document.getElementById('guard-name'),
    btnLogout: document.getElementById('btn-guard-logout'),
    loginModal: document.getElementById('modal-guard-login'),
    loginForm: document.getElementById('guard-login-form'),
    tabButtons: document.querySelectorAll('.tab-btn'),
    tabViews: document.querySelectorAll('.tab-view'),
    // Scanner
    qrInput: document.getElementById('qr-manual-input'),
    btnVerify: document.getElementById('btn-verify-code'),
    quickTestBtns: document.querySelectorAll('.quick-test-btn'),
    cardIdle: document.getElementById('card-state-idle'),
    cardResult: document.getElementById('card-state-result'),
    resultBanner: document.getElementById('result-banner'),
    resultIcon: document.getElementById('result-icon'),
    resultStatusText: document.getElementById('result-status-text'),
    resultTypeBadge: document.getElementById('result-type-badge'),
    resultAvatar: document.getElementById('result-avatar'),
    resultRoleChip: document.getElementById('result-role-chip'),
    resultPlate: document.getElementById('result-plate'),
    resultName: document.getElementById('result-name'),
    resultUnit: document.getElementById('result-unit'),
    resultZone: document.getElementById('result-zone'),
    resultPhone: document.getElementById('result-phone'),
    resultEntryType: document.getElementById('result-entry-type'),
    resultValidity: document.getElementById('result-validity'),
    resultReasonCard: document.getElementById('result-reason-card'),
    resultReasonText: document.getElementById('result-reason-text'),
    resultDebtDetails: document.getElementById('result-debt-details'),
    resultDebtAmount: document.getElementById('result-debt-amount'),
    resultDebtCount: document.getElementById('result-debt-count'),
    resultHostCard: document.getElementById('result-host-card'),
    resultHostName: document.getElementById('result-host-name'),
    resultHostUnit: document.getElementById('result-host-unit'),
    // Action buttons
    btnGrant: document.getElementById('btn-grant-access'),
    btnExit: document.getElementById('btn-record-exit'),
    btnReject: document.getElementById('btn-reject-access'),
    btnReset: document.getElementById('btn-reset-view'),
    btnEmergency: document.getElementById('btn-emergency-gate'),
    // Camera
    btnOpenCamera: document.getElementById('btn-open-camera'),
    btnCloseCamera: document.getElementById('btn-close-camera'),
    btnToggleTorch: document.getElementById('btn-toggle-torch'),
    btnSwitchCamera: document.getElementById('btn-switch-camera'),
    btnUploadQrPhoto: document.getElementById('btn-upload-qr-photo'),
    qrPhotoFileInput: document.getElementById('qr-photo-file-input'),
    cameraStatusText: document.getElementById('camera-status-text'),
    cameraModal: document.getElementById('camera-scanner-modal'),
    cameraVideo: document.getElementById('camera-video'),
    // Visits
    searchVisits: document.getElementById('search-visits-input'),
    visitsTbody: document.getElementById('visits-table-body'),
    // Delivery
    deliveryForm: document.getElementById('form-delivery'),
    deliveryCompany: document.getElementById('delivery-company'),
    companyPresetBtns: document.querySelectorAll('.preset-company-btn'),
    deliveryVisitorName: document.getElementById('delivery-visitor-name'),
    deliveryPlate: document.getElementById('delivery-plate'),
    deliveryUnit: document.getElementById('delivery-unit'),
    deliveryNotes: document.getElementById('delivery-notes'),
    // Logs
    logsTbody: document.getElementById('logs-table-body'),
    btnRefreshLogs: document.getElementById('btn-refresh-logs')
  };

  function isDemoEnvironment() {
    const h = window.location.hostname;
    return h === 'localhost' || h === '127.0.0.1' || new URLSearchParams(window.location.search).get('demo') === '1';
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

  function renderCasetaTableSkeleton(tbody, colCount, rows = 4) {
    if (!tbody) return;
    const trs = [];
    for (let r = 0; r < rows; r++) {
      trs.push(`<tr><td colspan="${colCount}" class="p-3"><div class="animate-pulse flex items-center gap-3"><div class="h-3.5 bg-slate-800 rounded w-1/4"></div><div class="h-3.5 bg-slate-800/80 rounded w-1/3"></div><div class="h-3.5 bg-slate-800/60 rounded w-1/5 ml-auto"></div></div></td></tr>`);
    }
    tbody.innerHTML = trs.join('');
  }

  function initDemoAndLoginHelpers() {
    if (isDemoEnvironment()) {
      const quickBar = document.getElementById('caseta-quick-demo-bar');
      if (quickBar) quickBar.classList.remove('hidden');
      const demoBox = document.getElementById('caseta-demo-box');
      if (demoBox) demoBox.classList.remove('hidden');
      const emailEl = document.getElementById('login-email');
      const passEl = document.getElementById('login-password');
      if (emailEl && !emailEl.value) emailEl.value = 'guardia@heylex.mx';
      if (passEl && !passEl.value) passEl.value = 'guardia123';
    }
    const forgotBtn = document.getElementById('caseta-forgot-pass-btn');
    if (forgotBtn) {
      forgotBtn.addEventListener('click', () => {
        if (window.HeylexUI?.openPasswordResetModal) {
          window.HeylexUI.openPasswordResetModal(document.getElementById('login-email')?.value || '');
        }
      });
    }
    if (el.searchVisits && el.searchVisits.parentElement && !el.searchVisits.parentElement.querySelector('.clear-search-btn')) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'clear-search-btn hidden absolute right-2 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full text-slate-400 hover:text-white hover:bg-slate-800 flex items-center justify-center';
      btn.setAttribute('aria-label', 'Limpiar búsqueda');
      btn.innerHTML = '<span class="material-symbols-outlined text-sm">close</span>';
      el.searchVisits.parentElement.appendChild(btn);
      const sync = () => btn.classList.toggle('hidden', !el.searchVisits.value);
      el.searchVisits.addEventListener('input', sync);
      btn.addEventListener('click', () => {
        el.searchVisits.value = '';
        sync();
        el.searchVisits.dispatchEvent(new Event('input', { bubbles: true }));
        el.searchVisits.focus();
      });
    }
  }

  /* =========================================================================
   * 1. AUDIO SYNTHESIZER (Web Audio API - Cero dependencias externas)
   * ======================================================================= */
  function getAudioContext() {
    if (!audioContext) {
      const AudioCtx = window.AudioContext || window.webkitAudioContext;
      if (AudioCtx) audioContext = new AudioCtx();
    }
    if (audioContext && audioContext.state === 'suspended') {
      audioContext.resume();
    }
    return audioContext;
  }

  function playTone(freq, duration, type = 'sine', startTime = 0) {
    if (!soundEnabled) return;
    try {
      const ctx = getAudioContext();
      if (!ctx) return;
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.type = type;
      osc.frequency.setValueAtTime(freq, ctx.currentTime + startTime);
      gain.gain.setValueAtTime(0.15, ctx.currentTime + startTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + startTime + duration);
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.start(ctx.currentTime + startTime);
      osc.stop(ctx.currentTime + startTime + duration);
    } catch (e) {
      console.warn('Audio play error:', e);
    }
  }

  function playSuccessChime() {
    playTone(587.33, 0.12, 'sine', 0);     // D5
    playTone(880.00, 0.35, 'triangle', 0.1); // A5
  }

  function playDeniedBuzzer() {
    playTone(180, 0.22, 'sawtooth', 0);
    playTone(130, 0.35, 'sawtooth', 0.15);
  }

  function playBeep() {
    playTone(1050, 0.05, 'sine', 0);
  }

  function updateSoundUI() {
    if (soundEnabled) {
      el.soundIcon.textContent = 'volume_up';
      el.soundBtn.classList.remove('text-red-400');
    } else {
      el.soundIcon.textContent = 'volume_off';
      el.soundBtn.classList.add('text-red-400');
    }
    localStorage.setItem('heylex_caseta_sound_enabled', soundEnabled ? 'true' : 'false');
  }

  /* =========================================================================
   * 2. LIVE DIGITAL CLOCK
   * ======================================================================= */
  function startClock() {
    function tick() {
      const now = new Date();
      if (el.clock) {
        el.clock.textContent = now.toLocaleTimeString('es-MX', { hour12: false });
      }
      if (el.date) {
        const days = ['DOMINGO', 'LUNES', 'MARTES', 'MIÉRCOLES', 'JUEVES', 'VIERNES', 'SÁBADO'];
        const months = ['ENE', 'FEB', 'MAR', 'ABR', 'MAY', 'JUN', 'JUL', 'AGO', 'SEP', 'OCT', 'NOV', 'DIC'];
        el.date.textContent = `${days[now.getDay()]} ${String(now.getDate()).padStart(2, '0')} ${months[now.getMonth()]} ${now.getFullYear()}`;
      }
    }
    tick();
    setInterval(tick, 1000);
  }

  /* =========================================================================
   * 3. AUTENTICACIÓN Y SESIÓN DEL OFICIAL DE CASETA
   * ======================================================================= */
  function initSession() {
    currentSession = window.HeylexAPI.getCurrentSession();
    const allowedRoles = ['GUARDIA', 'ADMINISTRADOR', 'ADMINISTRADOR_GENERAL', 'ROLE_ADMIN', 'ROLE_GUARD'];
    const userRole = (currentSession?.user?.role || '').toUpperCase();

    if (!currentSession || !allowedRoles.includes(userRole)) {
      currentSession = null;
      showLoginModal();
      return;
    }

    if (userRole === 'ADMINISTRADOR' && !currentSession.user?.communityLicense?.isActive) {
      if (el.loginModal) el.loginModal.classList.add('hidden');
      window.HeylexUI.alert({
        title: 'Licencia Inactiva',
        message: 'La licencia de tu fraccionamiento está inactiva o pendiente de pago. Actívala primero en el Panel Administrativo.',
        type: 'warning',
        okText: 'Ir al Panel'
      }).then(() => {
        window.location.href = 'admin.html';
      });
      return;
    }

    hideLoginModal();
    populateGuardProfile();
    applyCommunityScope(currentSession.user);
  }

  async function applyCommunityScope(user) {
    if (!user || !el.selectCommunity) return;
    const role = (user.role || '').toUpperCase();

    if (role !== 'ADMINISTRADOR_GENERAL') {
      const comm = user.community || { id: 'com_001', name: 'Fraccionamiento Asignado' };
      el.selectCommunity.innerHTML = '';
      const opt = document.createElement('option');
      opt.value = comm.id;
      opt.textContent = comm.name;
      el.selectCommunity.appendChild(opt);
      el.selectCommunity.value = comm.id;
      el.selectCommunity.disabled = true;
      el.selectCommunity.title = 'Fraccionamiento asignado a tu cuenta';
      currentCommunityId = comm.id;
      return;
    }

    el.selectCommunity.disabled = false;
    el.selectCommunity.title = '';
    try {
      const communities = await window.HeylexAPI.getAdminCommunities();
      if (Array.isArray(communities) && communities.length > 0) {
        el.selectCommunity.innerHTML = '';
        communities.forEach(c => {
          const opt = document.createElement('option');
          opt.value = c.id;
          opt.textContent = c.name;
          el.selectCommunity.appendChild(opt);
        });
        currentCommunityId = communities[0].id;
        el.selectCommunity.value = currentCommunityId;
      }
    } catch (e) {
      // Mantiene opciones por defecto si falla
    }
  }

  function formatCasetaRoleShort(role) {
    const r = (role || '').toUpperCase();
    if (r === 'ADMINISTRADOR_GENERAL') return 'Admin General';
    if (r === 'ADMINISTRADOR') return 'Administrador';
    return 'Guardia';
  }

  function updatePanelAdminButton(user) {
    const btn = document.getElementById('btn-caseta-panel-admin');
    if (!btn) return;
    const role = (user?.role || '').toUpperCase();
    const isAdmin = role === 'ADMINISTRADOR' || role === 'ADMINISTRADOR_GENERAL' || role === 'ROLE_ADMIN';
    const disabled = !isAdmin;

    btn.classList.toggle('pointer-events-none', disabled);
    btn.classList.toggle('opacity-40', disabled);
    btn.classList.toggle('cursor-not-allowed', disabled);
    if (disabled) {
      btn.setAttribute('aria-disabled', 'true');
      btn.setAttribute('tabindex', '-1');
      btn.title = 'Acceso exclusivo para Administradores';
    } else {
      btn.removeAttribute('aria-disabled');
      btn.removeAttribute('tabindex');
      btn.title = 'Ir al Panel de Administración';
    }
  }

  function updateCasetaHeaderUser(user) {
    updatePanelAdminButton(user);
    const badge = document.getElementById('caseta-header-user-badge');
    const nameEl = document.getElementById('caseta-header-user-name');
    const roleEl = document.getElementById('caseta-header-user-role');
    if (!badge || !nameEl || !roleEl) return;
    if (!badge.dataset.wiredAccount) {
      badge.dataset.wiredAccount = '1';
      badge.style.cursor = 'pointer';
      badge.title = 'Mi Perfil y Cambiar Contraseña';
      badge.addEventListener('click', () => {
        if (window.HeylexUI?.openAccountModal) {
          window.HeylexUI.openAccountModal((updated) => {
            if (currentSession?.user) {
              currentSession.user.name = updated.name;
              populateGuardProfile();
            }
          });
        }
      });
    }
    if (user && user.name) {
      nameEl.textContent = user.name;
      nameEl.title = user.name;
      roleEl.textContent = formatCasetaRoleShort(user.role);
      badge.classList.remove('hidden');
      badge.classList.add('flex');
    } else {
      nameEl.textContent = '';
      roleEl.textContent = '';
      badge.classList.add('hidden');
      badge.classList.remove('flex');
    }
  }

  function showLoginModal() {
    updateCasetaHeaderUser(null);
    el.loginModal.classList.remove('hidden');
  }

  function hideLoginModal() {
    el.loginModal.classList.add('hidden');
    if (el.qrInput) el.qrInput.focus();
  }

  function populateGuardProfile() {
    if (!currentSession || !currentSession.user) return;
    const u = currentSession.user;
    if (el.guardName) el.guardName.textContent = u.name || 'Oficial en Turno';
    if (el.guardAvatar && u.avatar) el.guardAvatar.src = u.avatar;
    updateCasetaHeaderUser(u);
  }

  /* =========================================================================
   * 4. TAB NAVIGATION
   * ======================================================================= */
  function switchTab(tabId) {
    el.tabButtons.forEach(btn => {
      if (btn.dataset.tab === tabId) {
        btn.classList.add('active', 'bg-brand-accent', 'text-brand-navy', 'shadow-md');
        btn.classList.remove('text-slate-400');
      } else {
        btn.classList.remove('active', 'bg-brand-accent', 'text-brand-navy', 'shadow-md');
        btn.classList.add('text-slate-400');
      }
    });
    document.querySelectorAll('.mobile-caseta-tab-btn').forEach(btn => {
      const isAct = btn.dataset.tab === tabId;
      btn.className = isAct
        ? 'mobile-caseta-tab-btn min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl bg-brand-accent text-brand-navy font-bold'
        : 'mobile-caseta-tab-btn min-h-[48px] flex flex-col items-center justify-center gap-0.5 rounded-xl text-slate-400 font-semibold';
    });

    el.tabViews.forEach(view => {
      if (view.id === `view-${tabId}`) {
        view.classList.remove('hidden');
      } else {
        view.classList.add('hidden');
      }
    });

    if (tabId === 'scanner') {
      setTimeout(() => el.qrInput?.focus(), 100);
    } else if (tabId === 'visits') {
      loadVisits();
    } else if (tabId === 'logs') {
      loadLogs();
    }
  }

  /* =========================================================================
   * 5. ESCÁNER & MOTOR DE VERIFICACIÓN (Pases, QR y Cruces)
   * ======================================================================= */
  async function handleVerify(payload) {
    const code = (payload || el.qrInput.value || '').trim();
    if (!code) {
      window.HeylexUI.alert({
        title: 'Campo Requerido',
        message: 'Por favor ingresa o escanea un código QR antes de verificar.',
        type: 'warning'
      });
      return;
    }

    playBeep();

    try {
      const res = await window.HeylexAPI.verifyPass(code, currentCommunityId);
      currentVerification = {
        code,
        ...res
      };
      renderVerificationResult(currentVerification);
    } catch (err) {
      console.error('Error al verificar pase:', err);
      window.HeylexUI.alert({
        title: 'Error de Verificación',
        message: err.message || 'No fue posible conectar con el servidor de caseta.',
        type: 'error'
      });
    }
  }

  function renderVerificationResult(data) {
    el.cardIdle.classList.add('hidden');
    el.cardResult.classList.remove('hidden');

    const isPermitted = data.permitted === true;
    const isResident = (data.type || '').toUpperCase() === 'RESIDENTE';

    // 1. Audio and Glow Feedback
    if (isPermitted) {
      playSuccessChime();
      el.cardResult.classList.add('status-glow-permitted');
      el.cardResult.classList.remove('status-glow-denied');
    } else {
      playDeniedBuzzer();
      el.cardResult.classList.add('status-glow-denied');
      el.cardResult.classList.remove('status-glow-permitted');
    }

    // 2. Banner Styling
    if (isPermitted) {
      el.resultBanner.className = 'p-4 sm:p-5 flex items-center justify-between gap-4 bg-emerald-600 text-white transition-colors duration-300';
      el.resultIcon.textContent = 'check_circle';
      el.resultStatusText.textContent = 'ACCESO CONCEDIDO';
      el.resultTypeBadge.className = 'px-3 py-1 rounded-full text-xs font-extrabold uppercase bg-emerald-800 text-white shadow';
    } else {
      el.resultBanner.className = 'p-4 sm:p-5 flex items-center justify-between gap-4 bg-red-600 text-white transition-colors duration-300';
      el.resultIcon.textContent = 'cancel';
      el.resultStatusText.textContent = 'ACCESO DENEGADO';
      el.resultTypeBadge.className = 'px-3 py-1 rounded-full text-xs font-extrabold uppercase bg-red-900 text-white shadow';
    }
    el.resultTypeBadge.textContent = isResident ? 'RESIDENTE' : (data.type || 'VISITANTE');

    // 3. Avatar, Role Chip & Plates
    el.resultAvatar.src = data.photo || (isResident ? 'avatars/male-1.png' : 'avatars/male-2.png');
    el.resultRoleChip.textContent = isResident ? 'RESIDENTE' : 'VISITA';
    el.resultRoleChip.className = isResident
      ? 'absolute -bottom-2 -right-2 px-2 py-0.5 rounded text-[10px] font-black uppercase bg-brand-accent text-brand-navy shadow'
      : 'absolute -bottom-2 -right-2 px-2 py-0.5 rounded text-[10px] font-black uppercase bg-blue-400 text-slate-900 shadow';

    const vehicles = Array.isArray(data.vehicles) ? data.vehicles : [];
    const primaryPlate = data.matchedPlate || data.vehiclePlate || (vehicles[0]?.plate) || 'SIN PLACAS / PEATONAL';
    el.resultPlate.textContent = primaryPlate;
    const vehListEl = document.getElementById('result-vehicles-list');
    if (vehListEl) {
      if (vehicles.length > 0) {
        vehListEl.innerHTML = vehicles.map(v => `
          <div class="px-2 py-1 rounded bg-slate-800/90 border border-slate-700 text-[10px] text-slate-200 flex items-center justify-between gap-1">
            <span class="font-mono font-bold text-brand-accent">${v.plate}</span>
            <span class="truncate text-slate-300">${v.brand} ${v.model}${v.color ? ' · ' + v.color : ''}</span>
          </div>
        `).join('');
        vehListEl.classList.remove('hidden');
      } else {
        vehListEl.innerHTML = '';
        vehListEl.classList.add('hidden');
      }
    }
    el.resultName.textContent = data.name || data.visitorName || 'Usuario No Identificado';
    el.resultUnit.textContent = data.unit || data.hostUnit || 'General';
    el.resultZone.textContent = data.zone || data.hostZone || 'Residencial Cumbres';
    el.resultPhone.textContent = data.phone || 'Teléfono no disponible';
    el.resultEntryType.textContent = (data.entryType || 'VEHICULAR').toUpperCase();
    el.resultValidity.textContent = isPermitted ? 'Vigencia: Activa y Autorizada' : 'Vigencia: Inactiva / Denegada';

    // 4. Reason Card
    if (isPermitted) {
      el.resultReasonCard.className = 'p-4 rounded-xl bg-emerald-950/40 border border-emerald-500/40 text-emerald-200 space-y-1';
      el.resultDebtDetails.classList.add('hidden');
    } else {
      el.resultReasonCard.className = 'p-4 rounded-xl bg-red-950/40 border border-red-500/40 text-red-200 space-y-2';
      if (data.overdueCount > 0 || data.debtAmount > 0) {
        el.resultDebtDetails.classList.remove('hidden');
        el.resultDebtAmount.textContent = `$${Number(data.debtAmount || 0).toLocaleString()} MXN`;
        el.resultDebtCount.textContent = data.overdueCount || 1;
      } else {
        el.resultDebtDetails.classList.add('hidden');
      }
    }
    el.resultReasonText.textContent = data.reason || (isPermitted ? 'Acceso autorizado conforme a protocolo.' : 'Acceso no permitido.');

    // 5. Host details for visitors
    if (!isResident && data.hostName) {
      el.resultHostCard.classList.remove('hidden');
      el.resultHostName.textContent = data.hostName;
      el.resultHostUnit.textContent = `${data.hostUnit || ''} (${data.hostZone || 'Privada Los Robles'})`;
    } else {
      el.resultHostCard.classList.add('hidden');
    }

    // 6. Action button states
    if (isPermitted) {
      el.btnGrant.classList.remove('opacity-50', 'pointer-events-none');
    } else {
      // Allow override if guard decides, but visual is distinct
      el.btnGrant.classList.remove('opacity-50', 'pointer-events-none');
    }

    // Desplazar suavemente a la tarjeta de verificación para retroalimentación visual inmediata
    const card = document.getElementById('verification-card');
    if (card) {
      card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }

  // Funciones globales para disparo instantáneo desde atributos HTML onclick
  window.quickVerify = function (code) {
    if (el.qrInput) el.qrInput.value = code;
    handleVerify(code);
  };

  window.manualVerify = function () {
    handleVerify();
  };

  function resetScannerView() {
    currentVerification = null;
    el.cardResult.classList.add('hidden');
    el.cardResult.classList.remove('status-glow-permitted', 'status-glow-denied');
    el.cardIdle.classList.remove('hidden');
    if (el.qrInput) {
      el.qrInput.value = '';
      el.qrInput.focus();
    }
  }

  /* =========================================================================
   * 6. CRUCE REGISTRATION & HARDWARE PLUMA
   * ======================================================================= */
  async function confirmCross(direction = 'entrada', overrideResult = null) {
    if (!currentVerification) {
      window.HeylexUI.alert({
        title: 'Sin Verificación Activa',
        message: 'Escanea primero un código antes de abrir la pluma o registrar cruce.',
        type: 'warning'
      });
      return;
    }

    const v = currentVerification;
    const finalResult = overrideResult || (v.permitted ? 'PERMITTED' : 'DENIED');

    try {
      const payload = {
        type: v.type || 'RESIDENTE',
        result: finalResult,
        direction,
        residentId: v.residentId || 0,
        visitId: v.visitId || 0,
        name: v.name || v.visitorName || 'Usuario',
        unit: v.unit || v.hostUnit || 'General',
        vehiclePlate: v.vehiclePlate || 'N/A',
        reason: v.reason || 'Cruce registrado en caseta'
      };

      await window.HeylexAPI.recordAccess(payload);

      if (finalResult === 'PERMITTED') {
        window.HeylexUI.toast({
          title: 'Pluma Abierta',
          message: `Cruce de ${direction.toUpperCase()} registrado para ${payload.name}.`,
          type: 'success'
        });
      } else {
        window.HeylexUI.toast({
          title: 'Cruce Rechazado',
          message: `Evento denegado asentado en bitácora forense.`,
          type: 'warning'
        });
      }

      resetScannerView();
    } catch (e) {
      window.HeylexUI.alert({
        title: 'Error de Bitácora',
        message: 'No fue posible asentar el cruce en el historial: ' + e.message,
        type: 'error'
      });
    }
  }

  /* =========================================================================
   * 7. APERTURA MANUAL DE EMERGENCIA (Mandatory Reason Dialog)
   * ======================================================================= */
  async function handleEmergencyGate() {
    const motivo = await window.HeylexUI.prompt({
      title: 'Apertura Manual de Emergencia',
      message: 'Indica el motivo justificado y circunstancia que amerita forzar la apertura de la pluma (Ambulancia, Policía, Bomberos, Falla Mecánica, Cero Energía):',
      placeholder: 'Ej. Ingreso de Ambulancia Cruz Roja por emergencia médica'
    });

    if (motivo === null) return; // Cancelado

    const cleanMotivo = motivo.trim();
    if (!cleanMotivo) {
      window.HeylexUI.alert({
        title: 'Motivo Obligatorio',
        message: 'Por estricto protocolo de seguridad, no es posible forzar la pluma sin asentar el motivo del oficial.',
        type: 'warning'
      });
      return;
    }

    try {
      await window.HeylexAPI.recordAccess({
        type: 'visita',
        result: 'PERMITTED',
        direction: 'entrada',
        name: 'APERTURA DE EMERGENCIA FORZADA',
        unit: 'Caseta General',
        vehiclePlate: 'EMERGENCIA',
        reason: `[PROTOCOLO DE EMERGENCIA]: ${cleanMotivo}`
      });

      playSuccessChime();
      window.HeylexUI.alert({
        title: 'Pluma Abierta por Emergencia',
        message: 'La barrera ha sido liberada y el evento quedó firmado digitalmente con tus credenciales de oficial en la bitácora.',
        type: 'success'
      });
      resetScannerView();
    } catch (err) {
      window.HeylexUI.alert({ title: 'Error', message: err.message, type: 'error' });
    }
  }

  /* =========================================================================
   * 8. WEBRTC LIVE CAMERA SCANNER (Android Chrome + iOS Safari + Foto QR)
   * ======================================================================= */
  let cameraScanTimer = null;
  let cameraActive = false;
  let cameraFacingMode = 'environment';
  let torchEnabled = false;
  let scanTick = 0;

  function setCameraStatus(msg) {
    if (el.cameraStatusText) el.cameraStatusText.textContent = msg;
  }

  function decodeCanvasWithJsQR(canvas, ctx, src, sx, sy, sw, sh, targetW, targetH) {
    if (typeof window.jsQR !== 'function' || !canvas || !ctx || sw <= 0 || sh <= 0) return null;
    canvas.width = targetW;
    canvas.height = targetH;
    ctx.drawImage(src, sx, sy, sw, sh, 0, 0, targetW, targetH);
    const imageData = ctx.getImageData(0, 0, targetW, targetH);
    const decoded = window.jsQR(imageData.data, imageData.width, imageData.height, {
      inversionAttempts: 'attemptBoth'
    });
    return decoded && decoded.data ? decoded.data : null;
  }

  async function requestCameraStream(preferredFacing) {
    const attempts = [
      {
        video: {
          facingMode: { ideal: preferredFacing },
          width: { ideal: 1280 },
          height: { ideal: 720 }
        },
        audio: false
      },
      { video: { facingMode: preferredFacing }, audio: false },
      { video: true, audio: false }
    ];
    let lastErr = null;
    for (const constraints of attempts) {
      try {
        return await navigator.mediaDevices.getUserMedia(constraints);
      } catch (err) {
        lastErr = err;
        if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError' || err.name === 'SecurityError')) {
          throw err;
        }
      }
    }
    throw lastErr || new Error('No se pudo inicializar ninguna cámara.');
  }

  async function startCamera(preferredFacing = cameraFacingMode) {
    const isLocalHost = window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1';
    if (!window.isSecureContext && !isLocalHost) {
      window.HeylexUI.alert({
        title: 'Conexión Segura (HTTPS) Requerida',
        message: 'Los navegadores móviles bloquean la cámara en sitios HTTP sin SSL. Abre HEYLEX por HTTPS o usa el ingreso manual / subida de foto del QR.',
        type: 'warning'
      });
      return;
    }

    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      window.HeylexUI.alert({
        title: 'Cámara No Soportada',
        message: 'Este navegador no soporta acceso WebRTC a la cámara. Utiliza el botón "Subir Foto QR" o ingresa el código manualmente.',
        type: 'warning'
      });
      return;
    }

    // Liberar cualquier stream previo antes de abrir uno nuevo
    stopCamera(true);
    cameraFacingMode = preferredFacing;

    // IMPORTANTE iOS Safari: mostrar el modal ANTES de invocar video.play()
    el.cameraModal.classList.remove('hidden');
    setCameraStatus('Iniciando cámara trasera...');

    try {
      cameraStream = await requestCameraStream(preferredFacing);
      const videoTrack = cameraStream.getVideoTracks()[0];

      el.cameraVideo.srcObject = cameraStream;
      el.cameraVideo.muted = true;
      el.cameraVideo.playsInline = true;
      el.cameraVideo.autoplay = true;
      el.cameraVideo.setAttribute('playsinline', 'true');
      el.cameraVideo.setAttribute('muted', '');
      el.cameraVideo.setAttribute('autoplay', '');

      await el.cameraVideo.play();

      // Activar enfoque continuo y detectar linterna si la cámara lo soporta
      torchEnabled = false;
      if (el.btnToggleTorch) el.btnToggleTorch.classList.add('hidden');
      if (videoTrack && typeof videoTrack.getCapabilities === 'function') {
        try {
          const caps = videoTrack.getCapabilities();
          if (caps.focusMode && caps.focusMode.includes('continuous')) {
            await videoTrack.applyConstraints({ advanced: [{ focusMode: 'continuous' }] });
          }
          if (caps.torch && el.btnToggleTorch) {
            el.btnToggleTorch.classList.remove('hidden');
          }
        } catch (_) { }
      }

      setCameraStatus('Cámara lista. Centra el código QR dentro del recuadro (15–25 cm).');

      const canvas = document.getElementById('camera-canvas');
      const ctx = canvas ? canvas.getContext('2d', { willReadFrequently: true }) : null;
      let detector = null;
      if ('BarcodeDetector' in window) {
        try {
          detector = new window.BarcodeDetector({ formats: ['qr_code'] });
        } catch (_) {
          detector = null;
        }
      }

      cameraActive = true;
      scanTick = 0;

      const scanFrame = async () => {
        if (!cameraActive || !cameraStream) return;

        try {
          const vw = el.cameraVideo.videoWidth;
          const vh = el.cameraVideo.videoHeight;
          if (el.cameraVideo.readyState >= 2 && vw > 0 && vh > 0) {
            // 1. Primero BarcodeDetector nativo (acelerado por hardware en Android Chrome)
            if (detector) {
              try {
                const barcodes = await detector.detect(el.cameraVideo);
                if (barcodes && barcodes.length > 0 && barcodes[0].rawValue) {
                  const raw = barcodes[0].rawValue;
                  stopCamera();
                  handleVerify(raw);
                  return;
                }
              } catch (_) { }
            }

            // 2. Decodificación universal con jsQR (iOS Safari, Firefox, Android, Desktop)
            if (typeof window.jsQR === 'function' && canvas && ctx) {
              scanTick++;
              let decodedText = null;

              if (scanTick % 2 === 1) {
                // Pasada A: cuadro completo reescalado rápido (máx 640px)
                const scale = Math.min(1, 640 / Math.max(vw, vh));
                const tw = Math.max(160, Math.round(vw * scale));
                const th = Math.max(160, Math.round(vh * scale));
                decodedText = decodeCanvasWithJsQR(canvas, ctx, el.cameraVideo, 0, 0, vw, vh, tw, th);
              } else {
                // Pasada B: recorte central de alta nitidez (68% del centro) para QR densos o en pantalla móvil
                const cropSize = Math.round(Math.min(vw, vh) * 0.68);
                const sx = Math.round((vw - cropSize) / 2);
                const sy = Math.round((vh - cropSize) / 2);
                const outSize = Math.min(560, cropSize);
                decodedText = decodeCanvasWithJsQR(canvas, ctx, el.cameraVideo, sx, sy, cropSize, cropSize, outSize, outSize);
              }

              if (decodedText) {
                stopCamera();
                handleVerify(decodedText);
                return;
              }
            }
          }
        } catch (_) { }

        if (cameraActive) {
          cameraScanTimer = setTimeout(scanFrame, 110);
        }
      };

      cameraScanTimer = setTimeout(scanFrame, 150);
    } catch (err) {
      stopCamera();
      let title = 'Error al Abrir Cámara';
      let msg = 'No se pudo iniciar la cámara del dispositivo. Usa "Subir Foto QR" o ingresa el código manualmente.';
      if (err && (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError')) {
        title = 'Permiso de Cámara Denegado';
        msg = 'Permite el acceso a la cámara en los ajustes del navegador (ícono de candado junto a la URL) y vuelve a intentarlo.';
      } else if (err && (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError')) {
        title = 'Cámara No Detectada';
        msg = 'No se detectó ninguna cámara disponible en este dispositivo. Usa "Subir Foto QR" o el ingreso manual.';
      } else if (err && (err.name === 'NotReadableError' || err.name === 'TrackStartError')) {
        title = 'Cámara Ocupada';
        msg = 'Otra aplicación o pestaña está usando la cámara. Ciérrala e intenta nuevamente.';
      }
      window.HeylexUI.alert({ title, message: msg, type: 'warning' });
    }
  }

  async function toggleCameraTorch() {
    if (!cameraStream) return;
    const track = cameraStream.getVideoTracks()[0];
    if (!track) return;
    try {
      torchEnabled = !torchEnabled;
      await track.applyConstraints({ advanced: [{ torch: torchEnabled }] });
      if (el.btnToggleTorch) {
        el.btnToggleTorch.classList.toggle('text-brand-accent', torchEnabled);
        el.btnToggleTorch.classList.toggle('border-brand-accent', torchEnabled);
      }
    } catch (_) {
      torchEnabled = false;
    }
  }

  async function decodeQrFromImageFile(file) {
    if (!file) return;
    setCameraStatus('Analizando imagen del código QR...');
    const imgUrl = URL.createObjectURL(file);
    try {
      const img = await new Promise((resolve, reject) => {
        const i = new Image();
        i.onload = () => resolve(i);
        i.onerror = () => reject(new Error('No se pudo leer la imagen seleccionada.'));
        i.src = imgUrl;
      });

      let decodedText = null;
      if ('BarcodeDetector' in window) {
        try {
          const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
          const barcodes = await detector.detect(img);
          if (barcodes && barcodes.length > 0 && barcodes[0].rawValue) {
            decodedText = barcodes[0].rawValue;
          }
        } catch (_) { }
      }

      if (!decodedText && typeof window.jsQR === 'function') {
        const canvas = document.getElementById('camera-canvas') || document.createElement('canvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const iw = img.naturalWidth || img.width;
        const ih = img.naturalHeight || img.height;
        const scales = [1200, 720];
        for (const maxDim of scales) {
          const s = Math.min(1, maxDim / Math.max(iw, ih));
          decodedText = decodeCanvasWithJsQR(canvas, ctx, img, 0, 0, iw, ih, Math.max(100, Math.round(iw * s)), Math.max(100, Math.round(ih * s)));
          if (decodedText) break;
        }
        if (!decodedText) {
          const crop = Math.round(Math.min(iw, ih) * 0.72);
          const sx = Math.round((iw - crop) / 2);
          const sy = Math.round((ih - crop) / 2);
          decodedText = decodeCanvasWithJsQR(canvas, ctx, img, sx, sy, crop, crop, Math.min(800, crop), Math.min(800, crop));
        }
      }

      if (decodedText) {
        stopCamera();
        handleVerify(decodedText);
      } else {
        window.HeylexUI.alert({
          title: 'QR No Reconocido en la Imagen',
          message: 'No se encontró un código QR legible en la fotografía. Intenta acercar más el QR con buena iluminación o ingresa el folio manualmente.',
          type: 'warning'
        });
      }
    } catch (err) {
      window.HeylexUI.alert({
        title: 'Error al Procesar Imagen',
        message: err.message || 'No se pudo analizar la imagen.',
        type: 'error'
      });
    } finally {
      URL.revokeObjectURL(imgUrl);
      if (el.qrPhotoFileInput) el.qrPhotoFileInput.value = '';
    }
  }

  function stopCamera(keepModalOpen = false) {
    cameraActive = false;
    torchEnabled = false;
    if (cameraScanTimer) {
      clearTimeout(cameraScanTimer);
      cameraScanTimer = null;
    }
    if (cameraStream) {
      cameraStream.getTracks().forEach(track => {
        try { track.stop(); } catch (_) { }
      });
      cameraStream = null;
    }
    if (el.cameraVideo) {
      el.cameraVideo.pause();
      el.cameraVideo.srcObject = null;
    }
    if (el.btnToggleTorch) {
      el.btnToggleTorch.classList.add('hidden');
      el.btnToggleTorch.classList.remove('text-brand-accent', 'border-brand-accent');
    }
    if (!keepModalOpen && el.cameraModal) {
      el.cameraModal.classList.add('hidden');
    }
  }

  /* =========================================================================
   * 9. VISITAS DEL DÍA (Search & Direct Entry)
   * ======================================================================= */
  async function loadVisits(search = '') {
    if (!el.visitsTbody) return;
    renderCasetaTableSkeleton(el.visitsTbody, 7, 4);

    try {
      const visits = await window.HeylexAPI.getGuardVisits(search, currentCommunityId);
      if (!visits || visits.length === 0) {
        el.visitsTbody.innerHTML = `<tr><td colspan="7" class="p-8 text-center text-slate-400">No hay visitas programadas registradas para hoy.</td></tr>`;
        return;
      }

      el.visitsTbody.innerHTML = visits.map(v => {
        const visitId = v.id ?? v.id_vp ?? '';
        const visitorName = v.visitorName || v.nombre_vp || 'Visitante';
        const vehiclePlate = v.vehiclePlate || v.placas_vp || 'N/A';
        const hostName = v.hostName || v.residente_nombre || 'Residente';
        const hostUnit = v.hostUnit || v.residente_unidad || 'General';
        const validToRaw = v.validTo || v.fechafin_vp || '';
        const rawStatus = String(v.status || v.estatus_vp || '').toLowerCase();
        const isActive = rawStatus === 'activo' || rawStatus === 'activa' || rawStatus === 'active';
        const statusBadge = isActive
          ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-950 text-emerald-400 border border-emerald-500/40">Activa</span>`
          : `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-slate-800 text-slate-400">${v.status || v.estatus_vp || 'Usada'}</span>`;
        const validToLabel = validToRaw
          ? new Date(String(validToRaw).replace(' ', 'T')).toLocaleString('es-MX', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' })
          : 'Hoy';

        return `
          <tr class="hover:bg-brand-card/70 transition-colors">
            <td class="p-3 font-bold text-white">${visitorName}</td>
            <td class="p-3 font-mono text-amber-300 font-bold">${vehiclePlate}</td>
            <td class="p-3 text-slate-300">${hostName}</td>
            <td class="p-3 text-slate-300">${hostUnit}</td>
            <td class="p-3 text-slate-400 text-[11px]">${validToLabel}</td>
            <td class="p-3">${statusBadge}</td>
            <td class="p-3 text-right">
              ${isActive ? `
                <button class="btn-direct-entry px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs uppercase shadow transition-all" data-id="${visitId}" data-name="${visitorName}" data-plate="${vehiclePlate}" data-unit="${hostUnit}">
                  Dar Entrada
                </button>
              ` : `<span class="text-slate-500 text-xs">—</span>`}
            </td>
          </tr>
        `;
      }).join('');
      hydrateMobileTableLabels(el.visitsTbody);

      // Wire up direct entry buttons
      el.visitsTbody.querySelectorAll('.btn-direct-entry').forEach(btn => {
        btn.onclick = async () => {
          const name = btn.dataset.name;
          const plate = btn.dataset.plate;
          const unit = btn.dataset.unit;
          const visitId = btn.dataset.id;

          await window.HeylexAPI.recordAccess({
            type: 'VISITANTE',
            result: 'PERMITTED',
            direction: 'entrada',
            visitId,
            name,
            unit,
            vehiclePlate: plate,
            reason: 'Acceso autorizado desde tabla de visitas del día'
          });

          playSuccessChime();
          window.HeylexUI.toast({
            title: 'Visita Autorizada',
            message: `Pluma abierta para ${name}.`,
            type: 'success'
          });
          loadVisits(el.searchVisits.value);
        };
      });

    } catch (e) {
      el.visitsTbody.innerHTML = `<tr><td colspan="7" class="p-6 text-center text-red-400">Error al cargar visitas: ${e.message}</td></tr>`;
    }
  }

  /* =========================================================================
   * 10. REGISTRO DE PAQUETERÍA Y DELIVERY EXPRÉS
   * ======================================================================= */
  function initDelivery() {
    el.companyPresetBtns.forEach(btn => {
      btn.onclick = () => {
        el.companyPresetBtns.forEach(b => {
          b.classList.remove('bg-brand-accent', 'text-brand-navy', 'border-brand-accent');
          b.classList.add('bg-brand-dark', 'text-white');
        });
        btn.classList.add('bg-brand-accent', 'text-brand-navy', 'border-brand-accent');
        btn.classList.remove('bg-brand-dark', 'text-white');
        el.deliveryCompany.value = btn.textContent.trim();
      };
    });

    // Default select first button (Amazon)
    if (el.companyPresetBtns[0]) {
      el.companyPresetBtns[0].click();
    }

    el.deliveryForm.onsubmit = async (e) => {
      e.preventDefault();
      const payload = {
        company: el.deliveryCompany.value,
        visitorName: el.deliveryVisitorName.value.trim() || el.deliveryCompany.value,
        vehiclePlate: el.deliveryPlate.value.trim().toUpperCase(),
        unit: el.deliveryUnit.value.trim(),
        notes: el.deliveryNotes.value.trim()
      };

      if (!payload.vehiclePlate || !payload.unit) {
        window.HeylexUI.alert({
          title: 'Datos Requeridos',
          message: 'Es obligatorio indicar las placas del vehículo y el lote destino.',
          type: 'warning'
        });
        return;
      }

      try {
        await window.HeylexAPI.registerDelivery(payload);
        playSuccessChime();
        window.HeylexUI.alert({
          title: 'Ingreso Autorizado',
          message: `Se abrió la pluma para ${payload.company} con placas ${payload.vehiclePlate} rumbo a ${payload.unit}.`,
          type: 'success'
        });

        // Reset fields
        el.deliveryVisitorName.value = '';
        el.deliveryPlate.value = '';
        el.deliveryUnit.value = '';
        el.deliveryNotes.value = '';

        // Switch to logs
        switchTab('logs');
      } catch (err) {
        window.HeylexUI.alert({
          title: 'Error de Registro',
          message: err.message,
          type: 'error'
        });
      }
    };
  }

  /* =========================================================================
   * 11. BITÁCORA FORENSE EN VIVO
   * ======================================================================= */
  async function loadLogs() {
    if (!el.logsTbody) return;
    renderCasetaTableSkeleton(el.logsTbody, 8, 5);

    try {
      const logs = await window.HeylexAPI.getAccessLogs(30);
      if (!logs || logs.length === 0) {
        el.logsTbody.innerHTML = `<tr><td colspan="8" class="p-8 text-center text-slate-400">Sin eventos de cruce recientes.</td></tr>`;
        return;
      }

      el.logsTbody.innerHTML = logs.map(l => {
        const isPermitted = (l.result || '').toLowerCase() === 'permitido';
        const resultBadge = isPermitted
          ? `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-emerald-950 text-emerald-400 border border-emerald-500/40">Permitido</span>`
          : `<span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase bg-red-950 text-red-400 border border-red-500/40">Denegado</span>`;

        const isEntry = (l.direction || '').toLowerCase() === 'entrada';
        const movementBadge = isEntry
          ? `<span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-blue-950 text-blue-400 border border-blue-500/30">Entrada</span>`
          : `<span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-950 text-amber-400 border border-amber-500/30">Salida</span>`;

        return `
          <tr class="hover:bg-brand-card/70 transition-colors">
            <td class="p-3 font-mono text-slate-400 text-[11px] whitespace-nowrap">${l.timestamp || 'Ahora'}</td>
            <td class="p-3 uppercase font-bold text-slate-300 text-[10px]">${l.type || 'Visita'}</td>
            <td class="p-3 font-bold text-white">${l.name || 'Usuario'}</td>
            <td class="p-3 text-slate-300">${l.unit || 'General'}</td>
            <td class="p-3 font-mono text-amber-300 font-bold">${l.vehiclePlate || 'N/A'}</td>
            <td class="p-3">${movementBadge}</td>
            <td class="p-3">${resultBadge}</td>
            <td class="p-3 text-slate-400 text-[11px] max-w-xs truncate">${l.reason || 'Cruce en caseta'}</td>
          </tr>
        `;
      }).join('');
      hydrateMobileTableLabels(el.logsTbody);
    } catch (e) {
      el.logsTbody.innerHTML = `<tr><td colspan="8" class="p-6 text-center text-red-400">Error al consultar bitácora: ${e.message}</td></tr>`;
    }
  }

  /* =========================================================================
   * 12. EVENT LISTENERS & INICIALIZACIÓN GENERAL
   * ======================================================================= */
  function setupEventListeners() {
    // Sound FX toggle
    el.soundBtn.onclick = () => {
      soundEnabled = !soundEnabled;
      updateSoundUI();
      if (soundEnabled) playBeep();
    };

    // Community selector
    el.selectCommunity.onchange = (e) => {
      currentCommunityId = e.target.value;
      window.HeylexUI.toast({
        title: 'Fraccionamiento Cambiado',
        message: `Caseta conectada a: ${e.target.options[e.target.selectedIndex].text}`,
        type: 'info'
      });
      resetScannerView();
      loadVisits();
    };

    // Logout
    el.btnLogout.onclick = async () => {
      const confirm = await window.HeylexUI.confirm({
        title: 'Cerrar Turno de Guardia',
        message: '¿Estás seguro de que deseas cerrar tu turno de caseta?',
        confirmText: 'Cerrar Turno',
        cancelText: 'Permanecer Activo'
      });
      if (confirm) {
        await window.HeylexAPI.logout();
        currentSession = null;
        showLoginModal();
      }
    };

    // Login form
    el.loginForm.onsubmit = async (e) => {
      e.preventDefault();
      const email = document.getElementById('login-email').value;
      const pass = document.getElementById('login-password').value;

      try {
        const session = await window.HeylexAPI.login(email, pass);
        const role = (session.user?.role || '').toUpperCase();
        if (role === 'RESIDENTE') {
          await window.HeylexAPI.logout();
          window.HeylexUI.alert({
            title: 'Acceso No Autorizado',
            message: 'La cuenta ingresada pertenece a un Residente. El módulo de caseta solo permite acceso a Oficiales de Seguridad y Administradores.',
            type: 'error'
          });
          return;
        }

        if (role === 'ADMINISTRADOR' && !session.user?.communityLicense?.isActive) {
          hideLoginModal();
          window.HeylexUI.alert({
            title: 'Licencia Inactiva',
            message: 'La licencia de tu fraccionamiento está inactiva o pendiente de pago. Actívala primero en el Panel Administrativo.',
            type: 'warning',
            okText: 'Ir al Panel'
          }).then(() => {
            window.location.href = 'admin.html';
          });
          return;
        }

        currentSession = session;
        hideLoginModal();
        populateGuardProfile();
        await applyCommunityScope(session.user);
        loadVisits();
        window.HeylexUI.toast({
          title: 'Sesión Iniciada',
          message: `Bienvenido Oficial ${session.user.name}`,
          type: 'success'
        });
        playSuccessChime();
      } catch (err) {
        window.HeylexUI.alert({
          title: 'Credenciales Inválidas',
          message: err.message || 'No fue posible iniciar sesión con esos datos.',
          type: 'error'
        });
      }
    };

    // Tabs (Desktop + Mobile Bottom Bar)
    el.tabButtons.forEach(btn => {
      btn.onclick = () => switchTab(btn.dataset.tab);
    });
    document.querySelectorAll('.mobile-caseta-tab-btn').forEach(btn => {
      btn.onclick = () => switchTab(btn.dataset.tab);
    });

    // Scanner input Enter key
    el.qrInput.onkeydown = (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        handleVerify();
      }
    };

    // Barcode scanner button
    el.btnVerify.onclick = () => handleVerify();

    // Quick test simulation buttons
    el.quickTestBtns.forEach(btn => {
      btn.onclick = () => {
        const code = btn.dataset.code;
        el.qrInput.value = code;
        handleVerify(code);
      };
    });

    // Action buttons in Verification Card
    el.btnGrant.onclick = () => confirmCross('entrada', 'PERMITTED');
    el.btnExit.onclick = () => confirmCross('salida', 'PERMITTED');
    el.btnReject.onclick = () => confirmCross('entrada', 'DENIED');
    el.btnReset.onclick = () => resetScannerView();
    el.btnEmergency.onclick = () => handleEmergencyGate();

    // Camera scanner
    el.btnOpenCamera.onclick = () => startCamera('environment');
    el.btnCloseCamera.onclick = () => stopCamera();
    if (el.btnToggleTorch) el.btnToggleTorch.onclick = () => toggleCameraTorch();
    if (el.btnSwitchCamera) {
      el.btnSwitchCamera.onclick = () => {
        const nextFacing = cameraFacingMode === 'environment' ? 'user' : 'environment';
        startCamera(nextFacing);
      };
    }
    if (el.btnUploadQrPhoto && el.qrPhotoFileInput) {
      el.btnUploadQrPhoto.onclick = () => el.qrPhotoFileInput.click();
      el.qrPhotoFileInput.onchange = (e) => {
        const file = e.target.files && e.target.files[0];
        if (file) decodeQrFromImageFile(file);
      };
    }
    window.addEventListener('pagehide', () => stopCamera());
    document.addEventListener('visibilitychange', () => {
      if (document.hidden && cameraStream) stopCamera();
    });

    // Visits search
    let visitSearchTimeout;
    el.searchVisits.oninput = (e) => {
      clearTimeout(visitSearchTimeout);
      visitSearchTimeout = setTimeout(() => {
        loadVisits(e.target.value);
      }, 300);
    };

    // Refresh logs
    el.btnRefreshLogs.onclick = () => loadLogs();

    // Global Key Listener for Barcode Gun Hardware Scanner (Typing characters rapidly anywhere on the page)
    let buffer = '';
    let lastKeyTime = Date.now();
    window.addEventListener('keydown', (e) => {
      // Si el usuario está escribiendo en un input text normal, dejarlo fluir
      const activeTag = document.activeElement ? document.activeElement.tagName.toLowerCase() : '';
      if (activeTag === 'input' || activeTag === 'textarea' || activeTag === 'select') {
        return;
      }

      const currentTime = Date.now();
      if (currentTime - lastKeyTime > 150) {
        buffer = '';
      }
      lastKeyTime = currentTime;

      if (e.key === 'Enter') {
        if (buffer.length > 2) {
          e.preventDefault();
          el.qrInput.value = buffer;
          handleVerify(buffer);
          buffer = '';
        }
      } else if (e.key.length === 1) {
        buffer += e.key;
      }
    });
  }

  async function handleQrQueryParam() {
    const params = new URLSearchParams(window.location.search);
    const qrParam = params.get('token') || params.get('qr');
    if (!qrParam) return;

    if (currentSession) {
      if (el.qrInput) el.qrInput.value = qrParam;
      await handleVerify(qrParam);
      return;
    }

    const modal = document.getElementById('public-qr-modal');
    if (!modal) return;
    if (el.loginModal) el.loginModal.classList.add('hidden');
    modal.classList.remove('hidden');

    const badge = document.getElementById('public-qr-badge');
    const title = document.getElementById('public-qr-title');
    const reason = document.getElementById('public-qr-reason');
    const holder = document.getElementById('public-qr-holder');
    const validity = document.getElementById('public-qr-validity');
    const icon = document.getElementById('public-qr-icon');
    const iconWrap = document.getElementById('public-qr-icon-wrap');
    const loginBtn = document.getElementById('public-qr-login-btn');

    if (loginBtn) {
      loginBtn.onclick = () => {
        modal.classList.add('hidden');
        showLoginModal();
      };
    }

    try {
      const data = await window.HeylexAPI.verifyQrLink(qrParam);
      if (data.valid) {
        badge.className = 'inline-block px-3 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-emerald-500/20 text-emerald-300 border border-emerald-500/40';
        badge.textContent = data.statusLabel || 'VÁLIDO · ACCESO PERMITIDO';
        title.textContent = data.type === 'VISITANTE' ? 'Invitación de Visita Válida' : 'Credencial de Residente Válida';
        reason.textContent = data.reason || 'Pase autorizado para acceso en caseta.';
        icon.textContent = 'verified';
        iconWrap.className = 'w-16 h-16 rounded-2xl bg-emerald-500/20 border border-emerald-400/50 flex items-center justify-center text-emerald-300 mx-auto shadow-md';
        if (data.holderName) {
          holder.textContent = `Titular: ${data.holderName}`;
          holder.classList.remove('hidden');
        }
        if (validity && data.validUntil) {
          validity.textContent = `Vigencia: ${data.validUntil}`;
          validity.classList.remove('hidden');
        }
      } else {
        badge.className = 'inline-block px-3 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-rose-500/20 text-rose-300 border border-rose-500/40';
        badge.textContent = data.statusLabel || 'INVÁLIDO / EXPIRADO';
        title.textContent = 'Acceso No Autorizado';
        reason.textContent = data.reason || 'El código QR es inválido, expiró o el usuario está vencido.';
        icon.textContent = 'gpp_bad';
        iconWrap.className = 'w-16 h-16 rounded-2xl bg-rose-500/20 border border-rose-400/50 flex items-center justify-center text-rose-300 mx-auto shadow-md';
      }
    } catch (err) {
      badge.className = 'inline-block px-3 py-1 rounded-full text-[11px] font-black uppercase tracking-wider bg-rose-500/20 text-rose-300 border border-rose-500/40';
      badge.textContent = 'ERROR DE VALIDACIÓN';
      title.textContent = 'No se pudo verificar el pase';
      reason.textContent = err.message || 'Verifica la conexión con el servidor.';
      icon.textContent = 'error';
    }
  }

  // =========================================================================
  // 13. MONITOREO EN VIVO DE ALERTAS DE EMERGENCIA (SOS) EN CASETA
  // =========================================================================
  let sosPollTimer = null;
  let lastSeenSosIds = new Set();

  async function pollCasetaEmergencies() {
    if (!currentSession || !window.HeylexAPI?.getIncidents) return;
    const banner = document.getElementById('caseta-sos-banner');
    const listEl = document.getElementById('caseta-sos-list');
    if (!banner || !listEl) return;

    try {
      const alerts = await window.HeylexAPI.getIncidents(currentCommunityId, { onlyActiveEmergencies: true });
      if (!alerts || alerts.length === 0) {
        banner.classList.add('hidden');
        listEl.innerHTML = '';
        return;
      }

      let hasNew = false;
      alerts.forEach(a => {
        if (!lastSeenSosIds.has(a.id)) {
          lastSeenSosIds.add(a.id);
          hasNew = true;
        }
      });
      if (hasNew && typeof playDeniedSound === 'function') {
        playDeniedSound();
      }

      listEl.innerHTML = alerts.map(a => `
        <div class="p-2.5 rounded-xl bg-black/40 border border-rose-500/50 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
          <div>
            <div class="font-black text-white">${a.residentName} · ${a.unit}</div>
            <div class="text-rose-200 text-[11px]">${a.description}${a.phone ? ' · Tel: ' + a.phone : ''}</div>
            <div class="text-[10px] font-mono text-rose-300 mt-0.5">${a.createdAt} · Estado: ${a.status.toUpperCase()}</div>
          </div>
          <div class="flex items-center gap-1.5 shrink-0">
            ${a.status === 'abierto' ? `<button type="button" class="caseta-sos-act-btn px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 font-black text-[11px] uppercase" data-id="${a.id}" data-st="en_proceso">En Camino</button>` : ''}
            <button type="button" class="caseta-sos-act-btn px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-black text-[11px] uppercase" data-id="${a.id}" data-st="resuelto">Resolver</button>
          </div>
        </div>
      `).join('');

      listEl.querySelectorAll('.caseta-sos-act-btn').forEach(btn => {
        btn.addEventListener('click', async () => {
          const id = btn.getAttribute('data-id');
          const st = btn.getAttribute('data-st');
          try {
            await window.HeylexAPI.updateIncident(id, {
              status: st,
              response: st === 'en_proceso' ? 'Oficial de Caseta en camino al domicilio.' : 'Emergencia atendida y controlada por Caseta.'
            });
            await pollCasetaEmergencies();
          } catch (err) {
            window.HeylexUI?.alert({ title: 'Error', message: err.message, type: 'error' });
          }
        });
      });

      banner.classList.remove('hidden');
    } catch (_) {}
  }

  function startSosMonitor() {
    if (sosPollTimer) clearInterval(sosPollTimer);
    pollCasetaEmergencies();
    sosPollTimer = setInterval(pollCasetaEmergencies, 12000);
  }

  // Inicialización robusta independientemente del ciclo de vida del DOM
  function init() {
    initDemoAndLoginHelpers();
    updateSoundUI();
    startClock();
    initSession();
    setupEventListeners();
    initDelivery();
    handleQrQueryParam();
    startSosMonitor();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }

})();

