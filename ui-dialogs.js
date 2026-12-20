/**
 * HeylexUI - Sistema de Diálogos Corporativos y Modales Emergentes
 * Reemplaza alert(), confirm() y prompt() por componentes visuales consistentes
 * con la paleta de colores y estilo institucional de HEYLEX.
 */

(function () {
  const HeylexUI = {
    // Alerta modal informativa o de error
    alert({ title = 'Aviso HEYLEX', message = '', type = 'info', okText = 'Entendido' }) {
      return new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 z-[100] bg-[#002546]/80 backdrop-blur-md flex items-center justify-center p-4 transition-opacity duration-200';
        
        let icon = 'info';
        let iconBg = 'bg-[#002546] text-[#d4f034]';
        let btnColor = 'bg-[#002546] text-[#d4f034] hover:bg-[#001c38]';

        if (type === 'error') {
          icon = 'error';
          iconBg = 'bg-red-100 text-red-700';
          btnColor = 'bg-red-700 text-white hover:bg-red-800';
        } else if (type === 'success') {
          icon = 'check_circle';
          iconBg = 'bg-lime-100 text-[#576500]';
          btnColor = 'bg-[#002546] text-[#d4f034] hover:bg-[#001c38]';
        } else if (type === 'warning') {
          icon = 'warning';
          iconBg = 'bg-amber-100 text-amber-800';
        }

        overlay.innerHTML = `
          <div class="bg-white text-gray-800 rounded-2xl max-w-md w-full p-4 sm:p-6 shadow-2xl border border-gray-200 transform transition-all duration-200 scale-95 space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center gap-3">
              <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl ${iconBg} flex items-center justify-center font-bold shrink-0">
                <span class="material-symbols-outlined text-2xl">${icon}</span>
              </div>
              <div class="min-w-0">
                <h3 class="font-bold text-[#002546] text-sm sm:text-base font-['Montserrat']">${title}</h3>
                <span class="text-[10px] font-bold uppercase tracking-wider text-gray-500">Notificación HEYLEX</span>
              </div>
            </div>
            <p class="text-xs text-gray-600 leading-relaxed font-['Montserrat'] whitespace-pre-line">${message}</p>
            <div class="pt-2 flex justify-end">
              <button id="heylex-alert-ok-btn" class="w-full sm:w-auto min-h-[44px] px-5 rounded-lg ${btnColor} font-bold text-xs uppercase shadow transition-all font-['Montserrat']">
                ${okText}
              </button>
            </div>
          </div>
        `;

        document.body.appendChild(overlay);
        setTimeout(() => {
          overlay.querySelector('.transform').classList.remove('scale-95');
          overlay.querySelector('.transform').classList.add('scale-100');
        }, 10);

        const btn = overlay.querySelector('#heylex-alert-ok-btn');
        btn.focus();
        btn.onclick = () => {
          overlay.remove();
          resolve(true);
        };
      });
    },

    // Confirmación modal (reemplaza window.confirm)
    confirm({ 
      title = '¿Confirmar Acción?', 
      message = '', 
      confirmText = 'Confirmar', 
      cancelText = 'Cancelar', 
      isDestructive = false 
    }) {
      return new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 z-[100] bg-[#002546]/80 backdrop-blur-md flex items-center justify-center p-4 transition-opacity duration-200';

        const iconBg = isDestructive ? 'bg-red-100 text-red-700' : 'bg-lime-100 text-[#576500]';
        const icon = isDestructive ? 'help_outline' : 'help';
        const confirmBtnColor = isDestructive 
          ? 'bg-red-700 hover:bg-red-800 text-white' 
          : 'bg-[#002546] hover:bg-[#001c38] text-[#d4f034]';

        overlay.innerHTML = `
          <div class="bg-white text-gray-800 rounded-2xl max-w-md w-full p-4 sm:p-6 shadow-2xl border border-gray-200 transform transition-all duration-200 scale-95 space-y-4 max-h-[90vh] overflow-y-auto">
            <div class="flex items-center gap-3">
              <div class="w-11 h-11 sm:w-12 sm:h-12 rounded-xl ${iconBg} flex items-center justify-center font-bold shrink-0">
                <span class="material-symbols-outlined text-2xl">${icon}</span>
              </div>
              <div class="min-w-0">
                <h3 class="font-bold text-[#002546] text-sm sm:text-base font-['Montserrat']">${title}</h3>
                <span class="text-[10px] font-bold uppercase tracking-wider text-gray-500">Confirmación Requerida</span>
              </div>
            </div>
            <p class="text-xs text-gray-600 leading-relaxed font-['Montserrat'] whitespace-pre-line">${message}</p>
            <div class="pt-2 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2">
              <button id="heylex-confirm-cancel-btn" class="w-full sm:w-auto min-h-[44px] px-4 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs uppercase transition-all font-['Montserrat']">
                ${cancelText}
              </button>
              <button id="heylex-confirm-accept-btn" class="h-10 px-5 rounded-lg ${confirmBtnColor} font-bold text-xs uppercase shadow transition-all font-['Montserrat']">
                ${confirmText}
              </button>
            </div>
          </div>
        `;

        document.body.appendChild(overlay);
        setTimeout(() => {
          overlay.querySelector('.transform').classList.remove('scale-95');
          overlay.querySelector('.transform').classList.add('scale-100');
        }, 10);

        overlay.querySelector('#heylex-confirm-cancel-btn').onclick = () => {
          overlay.remove();
          resolve(false);
        };

        overlay.querySelector('#heylex-confirm-accept-btn').onclick = () => {
          overlay.remove();
          resolve(true);
        };
      });
    },

    // Modal interactivo de creación de códigos de invitación (respetando cupo fijo del Plan)
    promptEnrollmentCode(options = {}) {
      const {
        allowAdmin = false,
        availableSlots = null,
        maxActivations = null,
        usedActivations = null,
        planName = '',
        communityName = '',
        isLicenseActive = true
      } = options || {};

      return new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 z-[100] bg-[#002546]/80 backdrop-blur-md flex items-center justify-center p-4 transition-opacity duration-200';

        const defaultRole = (!isLicenseActive && allowAdmin) ? 'administrador' : 'residente';
        const availNum = typeof availableSlots === 'number' ? Math.max(0, availableSlots) : null;
        const defaultUses = availNum !== null ? Math.max(1, Math.min(10, availNum)) : 10;

        const quotaBannerHtml = planName
          ? `<div class="p-3 rounded-xl ${isLicenseActive && (availNum === null || availNum > 0) ? 'bg-blue-50 border border-blue-200 text-[#002546]' : 'bg-amber-50 border border-amber-200 text-amber-900'} text-xs flex items-start gap-2.5">
               <span class="material-symbols-outlined text-base shrink-0 mt-0.5">${isLicenseActive ? 'workspace_premium' : 'warning'}</span>
               <div class="min-w-0 leading-snug">
                 <div class="font-bold">${communityName ? `${communityName} · ` : ''}${planName}</div>
                 <div class="text-[11px] opacity-85 mt-0.5">
                   ${isLicenseActive
                     ? `Cupo de residentes: <strong>${usedActivations ?? 0} / ${maxActivations ?? 0}</strong> usados · <strong>${availNum ?? 0} disponibles</strong>.`
                     : 'Licencia pendiente de activación: solo puedes emitir códigos ADM- para el Administrador del fraccionamiento.'}
                 </div>
               </div>
             </div>`
          : '';

        overlay.innerHTML = `
          <div class="bg-white rounded-2xl max-w-2xl w-full p-4 sm:p-6 shadow-2xl border border-gray-200 transform transition-all duration-200 scale-95 space-y-4 max-h-[90vh] overflow-y-auto font-['Montserrat']">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-gray-100">
              <div class="flex items-center gap-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-primary text-secondary-fixed flex items-center justify-center font-bold shadow-sm shrink-0">
                  <span class="material-symbols-outlined text-2xl">vpn_key</span>
                </div>
                <div class="min-w-0">
                  <h3 class="font-bold text-primary text-sm sm:text-base truncate">Generar Código de Invitación</h3>
                  <span class="text-[10px] font-bold uppercase tracking-wider text-gray-500">Auto-registro ligado al cupo del Plan</span>
                </div>
              </div>
              <button id="close-enroll-modal-btn" class="w-9 h-9 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-500 flex items-center justify-center transition-colors shrink-0">
                <span class="material-symbols-outlined text-lg">close</span>
              </button>
            </div>

            <div class="space-y-4">
              ${quotaBannerHtml}

              <div>
                <label class="block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-2 leading-none">Tipo de Cuenta a Invitar</label>
                <div class="grid grid-cols-1 ${allowAdmin ? 'sm:grid-cols-2' : ''} gap-3">
                  <label class="cursor-pointer border-2 ${defaultRole === 'residente' ? 'border-primary bg-primary/5' : 'border-gray-200 hover:border-gray-300'} rounded-xl p-3 flex flex-col gap-1 transition-all" id="label-role-resident">
                    <div class="flex items-center justify-between">
                      <span class="font-bold text-xs text-primary flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-sm">home</span> Residente (INV-)
                      </span>
                      <input type="radio" name="enroll-role" value="residente" ${defaultRole === 'residente' ? 'checked' : ''} class="accent-primary">
                    </div>
                    <span class="text-[11px] text-gray-500 leading-tight">Consume 1 cupo de tu Plan por cuenta creada. Permite generar QR propio y pases para invitados o paquetería.</span>
                  </label>

                  ${allowAdmin ? `
                  <label class="cursor-pointer border-2 ${defaultRole === 'administrador' ? 'border-primary bg-primary/5' : 'border-gray-200 hover:border-gray-300'} rounded-xl p-3 flex flex-col gap-1 transition-all" id="label-role-admin">
                    <div class="flex items-center justify-between">
                      <span class="font-bold text-xs text-gray-800 flex items-center gap-1.5">
                        <span class="material-symbols-outlined text-sm">admin_panel_settings</span> Administrador (ADM-)
                      </span>
                      <input type="radio" name="enroll-role" value="administrador" ${defaultRole === 'administrador' ? 'checked' : ''} class="accent-primary">
                    </div>
                    <span class="text-[11px] text-gray-500 leading-tight">No consume cupo de residentes. Permite al comité ingresar y activar la clave de licencia del fraccionamiento.</span>
                  </label>` : ''}
                </div>
              </div>

              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-end">
                <div>
                  <label id="enroll-max-uses-label" class="block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none">Usos Máximos</label>
                  <input type="number" id="enroll-max-uses" min="1" max="${availNum !== null && defaultRole === 'residente' ? Math.max(1, availNum) : 500}" value="${defaultUses}"
                    class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-bold text-gray-800 outline-none focus:border-primary bg-white box-border">
                </div>
                <div>
                  <label class="block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none">Vigencia del Código</label>
                  <select id="enroll-days-valid" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-semibold text-gray-800 outline-none focus:border-primary bg-white box-border">
                    <option value="7">7 días</option>
                    <option value="15">15 días</option>
                    <option value="30" selected>30 días (1 mes)</option>
                    <option value="90">90 días (3 meses)</option>
                    <option value="365">1 año</option>
                  </select>
                </div>
              </div>

              <div id="enroll-validation-error" class="hidden p-2.5 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-semibold"></div>
            </div>

            <div class="pt-3 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 border-t border-gray-100">
              <button id="cancel-enroll-modal-btn" class="w-full sm:w-auto min-h-[44px] sm:min-h-0 sm:h-10 px-4 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs uppercase transition-all">
                Cancelar
              </button>
              <button id="submit-enroll-modal-btn" class="w-full sm:w-auto min-h-[44px] sm:min-h-0 sm:h-10 px-5 rounded-lg bg-secondary-fixed text-primary hover:bg-secondary-fixed-dim font-bold text-xs uppercase shadow transition-all flex items-center justify-center gap-1.5">
                <span class="material-symbols-outlined text-base">vpn_key</span>
                <span>Crear Código</span>
              </button>
            </div>
          </div>
        `;

        document.body.appendChild(overlay);
        setTimeout(() => {
          overlay.querySelector('.transform').classList.remove('scale-95');
          overlay.querySelector('.transform').classList.add('scale-100');
        }, 10);

        const rRes = overlay.querySelector('#label-role-resident');
        const rAdm = overlay.querySelector('#label-role-admin');
        const usesInput = overlay.querySelector('#enroll-max-uses');
        const usesLabel = overlay.querySelector('#enroll-max-uses-label');
        const errBox = overlay.querySelector('#enroll-validation-error');
        const radios = overlay.querySelectorAll('input[name="enroll-role"]');

        const syncRoleConstraints = () => {
          const role = overlay.querySelector('input[name="enroll-role"]:checked')?.value || 'residente';
          errBox.classList.add('hidden');
          if (rRes && rAdm) {
            if (role === 'residente') {
              rRes.className = 'cursor-pointer border-2 border-primary bg-primary/5 rounded-xl p-3 flex flex-col gap-1 transition-all';
              rAdm.className = 'cursor-pointer border-2 border-gray-200 hover:border-gray-300 rounded-xl p-3 flex flex-col gap-1 transition-all';
            } else {
              rAdm.className = 'cursor-pointer border-2 border-primary bg-primary/5 rounded-xl p-3 flex flex-col gap-1 transition-all';
              rRes.className = 'cursor-pointer border-2 border-gray-200 hover:border-gray-300 rounded-xl p-3 flex flex-col gap-1 transition-all';
            }
          }
          if (role === 'administrador') {
            usesLabel.textContent = 'Usos Máximos (1 Admin por fracc.)';
            usesInput.value = '1';
            usesInput.max = '1';
            usesInput.readOnly = true;
            usesInput.classList.add('bg-gray-100', 'text-gray-500');
          } else if (role === 'residente' && availNum !== null) {
            usesInput.readOnly = false;
            usesInput.classList.remove('bg-gray-100', 'text-gray-500');
            usesLabel.textContent = `Usos Máximos (máx. ${availNum} libres)`;
            usesInput.max = String(Math.max(1, availNum));
            if (parseInt(usesInput.value, 10) > availNum && availNum > 0) {
              usesInput.value = String(availNum);
            }
          } else {
            usesInput.readOnly = false;
            usesInput.classList.remove('bg-gray-100', 'text-gray-500');
            usesLabel.textContent = 'Usos Máximos';
            usesInput.max = '500';
          }
        };
        syncRoleConstraints();
        radios.forEach(r => { r.onchange = syncRoleConstraints; });

        const closeModal = (data = null) => {
          overlay.remove();
          resolve(data);
        };

        overlay.querySelector('#close-enroll-modal-btn').onclick = () => closeModal(null);
        overlay.querySelector('#cancel-enroll-modal-btn').onclick = () => closeModal(null);

        overlay.querySelector('#submit-enroll-modal-btn').onclick = () => {
          const selectedRole = overlay.querySelector('input[name="enroll-role"]:checked')?.value || 'residente';
          const maxUses = parseInt(usesInput.value, 10);
          const days = parseInt(overlay.querySelector('#enroll-days-valid').value, 10);

          if (!Number.isInteger(maxUses) || maxUses < 1) {
            errBox.textContent = 'Indica al menos 1 uso máximo.';
            errBox.classList.remove('hidden');
            return;
          }
          if (selectedRole === 'residente' && !isLicenseActive) {
            errBox.textContent = 'La licencia del fraccionamiento debe estar activa para emitir códigos INV- de residentes.';
            errBox.classList.remove('hidden');
            return;
          }
          if (selectedRole === 'residente' && availNum !== null && maxUses > availNum) {
            errBox.textContent = availNum <= 0
              ? 'Tu Plan alcanzó el límite fijo de residentes (0 cupos disponibles).'
              : `No puedes superar el cupo libre de tu Plan (${availNum} residentes disponibles).`;
            errBox.classList.remove('hidden');
            return;
          }
          closeModal({ type: selectedRole, maxUses, days });
        };
      });
    },

    // Modal corporativo multipropósito (Finanzas, Recibos, Emisión de Cuotas)
    modal({ 
      title = 'Diálogo HEYLEX', 
      content = '', 
      confirmText = 'Aceptar', 
      cancelText = 'Cancelar', 
      maxWidth = 'max-w-lg', 
      onOpen = null 
    }) {
      return new Promise((resolve) => {
        const overlay = document.createElement('div');
        overlay.className = 'fixed inset-0 z-[100] bg-[#002546]/80 backdrop-blur-md flex items-center justify-center p-4 transition-opacity duration-200';

        let headerIcon = 'point_of_sale';
        let badgeText = 'Módulo Administrativo HEYLEX';
        if (title.toLowerCase().includes('recibo')) {
          headerIcon = 'receipt_long';
          badgeText = 'Comprobante Digital Oficial';
        } else if (title.toLowerCase().includes('cuota')) {
          headerIcon = 'add_circle';
          badgeText = 'Gestión Contable Residencial';
        } else if (title.toLowerCase().includes('fraccionamiento')) {
          headerIcon = 'location_city';
          badgeText = 'Catálogo de Inmuebles HEYLEX';
        } else if (title.toLowerCase().includes('usuario')) {
          headerIcon = 'person_add';
          badgeText = 'Padrón y Control de Acceso';
        }

        overlay.innerHTML = `
          <div class="bg-white text-gray-800 rounded-2xl ${maxWidth} w-full p-4 sm:p-6 shadow-2xl border border-gray-200 transform transition-all duration-200 scale-95 space-y-4 max-h-[90vh] flex flex-col font-['Montserrat']">
            <div class="flex items-center justify-between gap-2 pb-3 border-b border-gray-100 shrink-0">
              <div class="flex items-center gap-3 min-w-0">
                <div class="w-10 h-10 rounded-xl bg-[#002546] text-[#d4f034] flex items-center justify-center font-bold shadow-sm shrink-0">
                  <span class="material-symbols-outlined text-2xl">${headerIcon}</span>
                </div>
                <div class="min-w-0">
                  <h3 class="font-bold text-[#002546] text-sm sm:text-base leading-tight truncate">${title}</h3>
                  <span class="text-[10px] font-bold uppercase tracking-wider text-gray-500">${badgeText}</span>
                </div>
              </div>
              <button id="heylex-generic-modal-close" class="w-11 h-11 sm:w-9 sm:h-9 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-500 flex items-center justify-center transition-colors shrink-0">
                <span class="material-symbols-outlined text-lg">close</span>
              </button>
            </div>

            <div class="overflow-y-auto pr-1 flex-1 space-y-3" id="heylex-generic-modal-body">
              ${typeof content === 'string' ? content : ''}
            </div>

            <div class="pt-3 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2 border-t border-gray-100 shrink-0">
              <button id="heylex-generic-modal-cancel" class="w-full sm:w-auto min-h-[44px] px-4 rounded-lg bg-gray-100 hover:bg-gray-200 text-gray-700 font-bold text-xs uppercase transition-all font-['Montserrat']">
                ${cancelText}
              </button>
              <button id="heylex-generic-modal-confirm" class="w-full sm:w-auto min-h-[44px] px-5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs uppercase shadow transition-all flex items-center justify-center gap-1.5 shadow-emerald-600/20 font-['Montserrat']">
                <span class="material-symbols-outlined text-base">check_circle</span>
                <span>${confirmText}</span>
              </button>
            </div>
          </div>
        `;

        if (content instanceof HTMLElement) {
          overlay.querySelector('#heylex-generic-modal-body').appendChild(content);
        }

        document.body.appendChild(overlay);

        setTimeout(() => {
          overlay.querySelector('.transform')?.classList.remove('scale-95');
          overlay.querySelector('.transform')?.classList.add('scale-100');
        }, 10);

        const card = overlay.querySelector('.transform');

        const closeModal = (confirmed) => {
          if (card) {
            card.classList.remove('scale-100');
            card.classList.add('scale-95');
          }
          overlay.classList.add('opacity-0');
          // Resolvemos antes de desmontar para que código síncrono del llamador pueda leer el formulario
          resolve(confirmed);
          setTimeout(() => {
            overlay.remove();
          }, 150);
        };

        const closeBtn = overlay.querySelector('#heylex-generic-modal-close');
        const cancelBtn = overlay.querySelector('#heylex-generic-modal-cancel');
        const confirmBtn = overlay.querySelector('#heylex-generic-modal-confirm');

        if (closeBtn) closeBtn.onclick = () => closeModal(false);
        if (cancelBtn) cancelBtn.onclick = () => closeModal(false);
        if (confirmBtn) confirmBtn.onclick = () => closeModal(true);

        const onKeyDown = (e) => {
          if (e.key === 'Escape') {
            document.removeEventListener('keydown', onKeyDown);
            closeModal(false);
          }
        };
        document.addEventListener('keydown', onKeyDown);

        if (typeof onOpen === 'function') {
          try {
            onOpen(overlay);
          } catch (err) {
            console.error('[HeylexUI.modal onOpen error]:', err);
          }
        }
      });
    },

    // Diálogo de captura de texto (reemplaza window.prompt() nativo)
    prompt({ title = 'Ingresar Información', message = '', placeholder = '', defaultValue = '', confirmText = 'Confirmar', cancelText = 'Cancelar', multiline = true } = {}) {
      return new Promise((resolve) => {
        const inputHtml = multiline
          ? `<textarea id="heylex-prompt-input" rows="3" placeholder="${String(placeholder).replace(/"/g, '&quot;')}" class="w-full p-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-[#002546] focus:outline-none bg-white">${String(defaultValue).replace(/</g, '&lt;')}</textarea>`
          : `<input type="text" id="heylex-prompt-input" value="${String(defaultValue).replace(/"/g, '&quot;')}" placeholder="${String(placeholder).replace(/"/g, '&quot;')}" class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-[#002546] focus:outline-none bg-white">`;

        const content = `
          <div class="space-y-3 text-left">
            ${message ? `<p class="text-xs text-gray-600 leading-relaxed">${String(message).replace(/</g, '&lt;')}</p>` : ''}
            ${inputHtml}
          </div>
        `;

        let capturedValue = '';
        this.modal({
          title,
          content,
          confirmText,
          cancelText,
          maxWidth: 'max-w-md',
          onOpen: (overlay) => {
            const inp = overlay.querySelector('#heylex-prompt-input');
            if (inp) {
              setTimeout(() => inp.focus(), 60);
              inp.addEventListener('input', () => { capturedValue = inp.value; });
              capturedValue = inp.value;
            }
          }
        }).then((confirmed) => {
          if (!confirmed) resolve(null);
          else resolve(capturedValue);
        });
      });
    },

    // Modal compartido: Mi Perfil y Cambio de Contraseña (para Portal, Admin y Caseta)
    async openAccountModal(onProfileUpdated) {
      const api = window.HeylexAPI;
      const session = api?.getCurrentSession ? api.getCurrentSession() : null;
      if (!session || !session.user) {
        this.alert({ title: 'Sesión Requerida', message: 'Inicia sesión para gestionar tu cuenta.', type: 'warning' });
        return;
      }

      let profile = {
        firstName: (session.user.name || '').split(' ')[0] || '',
        lastName: (session.user.name || '').split(' ').slice(1, 2).join(' ') || '',
        secondLastName: (session.user.name || '').split(' ').slice(2).join(' ') || '',
        phone: session.user.phone || ''
      };
      try {
        const fetched = await api.getMyProfile();
        if (fetched) profile = { ...profile, ...fetched };
      } catch (e) {}

      const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
      const labelCls = 'block text-[11px] font-bold uppercase tracking-wide text-gray-700 mb-1.5 leading-none';
      const inputCls = 'w-full h-10 px-3 rounded-xl border border-gray-300 text-xs text-gray-800 focus:border-[#002546] focus:outline-none bg-white box-border';

      const formHtml = `
        <div class="space-y-4 text-left">
          <div class="p-3 rounded-xl bg-blue-50/70 border border-blue-200 text-xs text-[#002546] flex items-center justify-between gap-2">
            <div>
              <div class="font-bold">${esc(session.user.email)}</div>
              <div class="text-[11px] text-gray-600">Rol: <strong>${esc(session.user.role)}</strong></div>
            </div>
            <span class="material-symbols-outlined text-xl text-[#002546]">manage_accounts</span>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <div>
              <label class="${labelCls}">Nombre(s) *</label>
              <input type="text" id="acc-first-name" value="${esc(profile.firstName)}" class="${inputCls}">
            </div>
            <div>
              <label class="${labelCls}">Apellido Paterno *</label>
              <input type="text" id="acc-last-name" value="${esc(profile.lastName)}" class="${inputCls}">
            </div>
            <div>
              <label class="${labelCls}">Teléfono Móvil</label>
              <input type="text" id="acc-phone" value="${esc(profile.phone)}" placeholder="+52 993 000 0000" class="${inputCls}">
            </div>
          </div>

          <div class="pt-3 border-t border-gray-100 space-y-2.5">
            <div class="text-[10px] font-bold uppercase tracking-wider text-gray-400">Cambiar Contraseña (Opcional)</div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
              <div>
                <label class="${labelCls}">Contraseña Actual</label>
                <input type="password" id="acc-curr-pass" placeholder="Solo si deseas cambiarla" class="${inputCls}">
              </div>
              <div>
                <label class="${labelCls}">Nueva Contraseña</label>
                <input type="password" id="acc-new-pass" placeholder="Mínimo 6 caracteres" class="${inputCls}">
              </div>
              <div>
                <label class="${labelCls}">Confirmar Nueva</label>
                <input type="password" id="acc-conf-pass" placeholder="Repetir contraseña" class="${inputCls}">
              </div>
            </div>
          </div>
        </div>
      `;

      const confirmed = await this.modal({
        title: 'Mi Perfil y Seguridad',
        content: formHtml,
        confirmText: 'Guardar Cambios',
        cancelText: 'Cerrar',
        maxWidth: 'max-w-2xl'
      });
      if (!confirmed) return;

      const firstName = (document.getElementById('acc-first-name')?.value || '').trim();
      const lastName = (document.getElementById('acc-last-name')?.value || '').trim();
      const phone = (document.getElementById('acc-phone')?.value || '').trim();
      const currPass = document.getElementById('acc-curr-pass')?.value || '';
      const newPass = document.getElementById('acc-new-pass')?.value || '';
      const confPass = document.getElementById('acc-conf-pass')?.value || '';

      if (!firstName || !lastName) {
        this.alert({ title: 'Datos Incompletos', message: 'Nombre y apellido paterno son obligatorios.', type: 'warning' });
        return;
      }

      if (currPass || newPass || confPass) {
        if (!currPass || newPass.length < 6) {
          this.alert({ title: 'Contraseña Inválida', message: 'Ingresa tu contraseña actual y una nueva de al menos 6 caracteres.', type: 'warning' });
          return;
        }
        if (newPass !== confPass) {
          this.alert({ title: 'No Coinciden', message: 'La nueva contraseña y su confirmación no coinciden.', type: 'warning' });
          return;
        }
      }

      try {
        const updatedProfile = await api.updateMyProfile({
          firstName,
          lastName,
          secondLastName: profile.secondLastName || '',
          phone
        });
        if (currPass && newPass) {
          await api.changePassword(currPass, newPass);
        }
        if (typeof onProfileUpdated === 'function') {
          onProfileUpdated(updatedProfile);
        }
        this.toast({
          title: 'Cuenta Actualizada',
          message: currPass ? 'Perfil y contraseña guardados correctamente.' : 'Datos de contacto actualizados.',
          type: 'success'
        });
      } catch (err) {
        this.alert({
          title: 'No se pudo actualizar',
          message: err.message || 'Ocurrió un error al guardar los cambios.',
          type: 'error'
        });
      }
    },

    // Modal compartido de Recuperación de Contraseña por código temporal (15 min)
    openPasswordResetModal(prefillEmail = '') {
      const overlay = document.createElement('div');
      overlay.className = 'fixed inset-0 z-[120] bg-[#002546]/80 backdrop-blur-md flex items-center justify-center p-4';
      const esc = (v) => String(v ?? '').replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');

      overlay.innerHTML = `
        <div class="bg-white text-gray-800 rounded-2xl max-w-md w-full p-5 sm:p-6 shadow-2xl border border-gray-200 space-y-4 font-['Montserrat']">
          <div class="flex items-center justify-between gap-2 pb-3 border-b border-gray-100">
            <div class="flex items-center gap-2.5">
              <div class="w-10 h-10 rounded-xl bg-[#002546] text-[#d4f034] flex items-center justify-center shrink-0">
                <span class="material-symbols-outlined text-2xl">lock_reset</span>
              </div>
              <div>
                <h3 class="font-bold text-[#002546] text-sm sm:text-base leading-tight">Recuperar Contraseña</h3>
                <span class="text-[10px] font-bold uppercase tracking-wider text-gray-500">Código temporal de seguridad (15 min)</span>
              </div>
            </div>
            <button type="button" id="hlx-reset-close" class="w-9 h-9 rounded-full bg-gray-100 hover:bg-gray-200 text-gray-500 flex items-center justify-center">
              <span class="material-symbols-outlined text-lg">close</span>
            </button>
          </div>

          <div id="hlx-reset-msg" class="hidden p-3 rounded-xl text-xs font-semibold"></div>

          <!-- Paso 1: Solicitar código -->
          <form id="hlx-reset-step1" class="space-y-3">
            <p class="text-xs text-gray-600 leading-relaxed">
              Ingresa el correo electrónico de tu cuenta HEYLEX. Te enviaremos un código temporal de un solo uso para definir una nueva contraseña.
            </p>
            <div>
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Correo Electrónico *</label>
              <input type="email" id="hlx-reset-email" value="${esc(prefillEmail)}" required placeholder="tu.correo@heylex.mx"
                class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs focus:border-[#002546] outline-none">
            </div>
            <div class="flex items-center justify-between gap-2 pt-1">
              <button type="button" id="hlx-reset-have-code" class="text-[11px] font-bold text-[#002546] hover:underline">Ya tengo un código</button>
              <button type="submit" id="hlx-reset-send-btn" class="h-10 px-4 rounded-xl bg-[#002546] text-[#d4f034] font-bold text-xs uppercase tracking-wider shadow-sm hover:opacity-95">
                Enviar Código
              </button>
            </div>
          </form>

          <!-- Paso 2: Confirmar código + nueva contraseña -->
          <form id="hlx-reset-step2" class="hidden space-y-3">
            <div>
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Código Temporal (8 caracteres) *</label>
              <input type="text" id="hlx-reset-code" required maxlength="16" placeholder="Ej. A1B2C3D4"
                class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs font-mono uppercase tracking-widest focus:border-[#002546] outline-none">
            </div>
            <div>
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Nueva Contraseña (mín. 6 caracteres) *</label>
              <input type="password" id="hlx-reset-newpass" required minlength="6" placeholder="••••••••"
                class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs focus:border-[#002546] outline-none">
            </div>
            <div>
              <label class="block text-[11px] font-bold uppercase text-gray-700 mb-1">Confirmar Nueva Contraseña *</label>
              <input type="password" id="hlx-reset-confirmpass" required minlength="6" placeholder="••••••••"
                class="w-full h-10 px-3 rounded-xl border border-gray-300 text-xs focus:border-[#002546] outline-none">
            </div>
            <div class="flex items-center justify-between gap-2 pt-1">
              <button type="button" id="hlx-reset-back-btn" class="text-[11px] font-semibold text-gray-500 hover:text-gray-800">← Volver</button>
              <button type="submit" id="hlx-reset-apply-btn" class="h-10 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs uppercase tracking-wider shadow-sm">
                Actualizar Contraseña
              </button>
            </div>
          </form>

          <div class="pt-2 border-t border-gray-100 text-[11px] text-gray-500 flex items-center justify-between">
            <span>¿Sin acceso a tu correo?</span>
            <a href="https://wa.me/529933784115?text=Hola%20Soporte%20HEYLEX,%20necesito%20ayuda%20para%20recuperar%20mi%20cuenta" target="_blank" class="font-bold text-[#002546] hover:underline">Soporte WhatsApp</a>
          </div>
        </div>
      `;

      document.body.appendChild(overlay);
      const close = () => overlay.remove();
      overlay.querySelector('#hlx-reset-close').onclick = close;
      overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });

      const msgEl = overlay.querySelector('#hlx-reset-msg');
      const step1 = overlay.querySelector('#hlx-reset-step1');
      const step2 = overlay.querySelector('#hlx-reset-step2');
      const emailInput = overlay.querySelector('#hlx-reset-email');
      const codeInput = overlay.querySelector('#hlx-reset-code');

      const showMsg = (text, kind = 'info') => {
        const cls = {
          info: 'bg-blue-50 text-blue-800 border border-blue-200',
          success: 'bg-emerald-50 text-emerald-800 border border-emerald-200',
          error: 'bg-rose-50 text-rose-700 border border-rose-200'
        }[kind] || 'bg-gray-50 text-gray-700';
        msgEl.className = `p-3 rounded-xl text-xs font-semibold ${cls}`;
        msgEl.textContent = text;
        msgEl.classList.remove('hidden');
      };

      overlay.querySelector('#hlx-reset-have-code').onclick = () => {
        step1.classList.add('hidden');
        step2.classList.remove('hidden');
        codeInput.focus();
      };
      overlay.querySelector('#hlx-reset-back-btn').onclick = () => {
        step2.classList.add('hidden');
        step1.classList.remove('hidden');
      };

      step1.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const email = emailInput.value.trim();
        const btn = overlay.querySelector('#hlx-reset-send-btn');
        btn.disabled = true;
        btn.textContent = 'Enviando...';
        try {
          const res = await window.HeylexAPI.requestPasswordReset(email);
          let txt = res.message || 'Código enviado. Revisa tu bandeja de entrada o correo no deseado.';
          if (res.devResetCode) {
            txt += ` (Código en entorno local: ${res.devResetCode})`;
            codeInput.value = res.devResetCode;
          }
          showMsg(txt, 'success');
          step1.classList.add('hidden');
          step2.classList.remove('hidden');
          codeInput.focus();
        } catch (err) {
          showMsg(err.message || 'No se pudo procesar la solicitud.', 'error');
        } finally {
          btn.disabled = false;
          btn.textContent = 'Enviar Código';
        }
      });

      step2.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        const email = emailInput.value.trim();
        const code = codeInput.value.trim();
        const p1 = overlay.querySelector('#hlx-reset-newpass').value;
        const p2 = overlay.querySelector('#hlx-reset-confirmpass').value;
        if (p1 !== p2) {
          showMsg('Las contraseñas no coinciden.', 'error');
          return;
        }
        const btn = overlay.querySelector('#hlx-reset-apply-btn');
        btn.disabled = true;
        btn.textContent = 'Guardando...';
        try {
          const res = await window.HeylexAPI.resetPassword(email, code, p1);
          close();
          this.alert({
            title: 'Contraseña Restablecida',
            message: res.message || 'Tu contraseña se actualizó y las sesiones anteriores fueron cerradas por seguridad.',
            type: 'success'
          });
        } catch (err) {
          showMsg(err.message || 'No se pudo actualizar la contraseña.', 'error');
        } finally {
          btn.disabled = false;
          btn.textContent = 'Actualizar Contraseña';
        }
      });
    },

    // Notificación flotante (Toast)
    toast({ title = '', message = '', type = 'info', duration = 3500 } = {}) {
      let container = document.getElementById('heylex-toast-container');
      if (!container) {
        container = document.createElement('div');
        container.id = 'heylex-toast-container';
        container.className = 'fixed bottom-5 right-5 z-[110] flex flex-col gap-2 max-w-sm w-full pointer-events-none px-4 sm:px-0';
        document.body.appendChild(container);
      }

      const styles = {
        success: { icon: 'check_circle', iconColor: 'text-[#d4f034]', border: 'border-[#d4f034]/40' },
        error: { icon: 'error', iconColor: 'text-red-400', border: 'border-red-500/40' },
        warning: { icon: 'warning', iconColor: 'text-amber-400', border: 'border-amber-500/40' },
        info: { icon: 'info', iconColor: 'text-sky-300', border: 'border-sky-400/40' }
      };
      const cfg = styles[type] || styles.info;

      const el = document.createElement('div');
      el.className = `pointer-events-auto bg-[#002546] text-white px-4 py-3 rounded-xl shadow-2xl border ${cfg.border} flex items-start gap-3 text-xs font-['Montserrat'] transition-all duration-200 opacity-0 translate-y-2`;
      el.innerHTML = `
        <span class="material-symbols-outlined ${cfg.iconColor} text-lg shrink-0 mt-0.5">${cfg.icon}</span>
        <div class="min-w-0 flex-1">
          ${title ? `<div class="font-bold text-white leading-tight">${title}</div>` : ''}
          ${message ? `<div class="text-[11px] text-slate-200 mt-0.5 leading-snug">${message}</div>` : ''}
        </div>
      `;

      container.appendChild(el);
      setTimeout(() => {
        el.classList.remove('opacity-0', 'translate-y-2');
      }, 10);

      setTimeout(() => {
        el.classList.add('opacity-0', 'translate-y-2');
        setTimeout(() => el.remove(), 200);
      }, duration);
    }
  };

  window.HeylexUI = HeylexUI;
})();

