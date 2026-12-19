// payment-modal.js — Pantalla de Pago Propia de HEYLEX (Stripe Payment Element + Sandbox)
(function () {
  let stripeLoaderPromise = null;

  function loadStripeJs() {
    if (window.Stripe) return Promise.resolve(window.Stripe);
    if (stripeLoaderPromise) return stripeLoaderPromise;
    stripeLoaderPromise = new Promise((resolve, reject) => {
      const s = document.createElement('script');
      s.src = 'https://js.stripe.com/v3/';
      s.async = true;
      s.onload = () => (window.Stripe ? resolve(window.Stripe) : reject(new Error('Stripe.js no se cargó correctamente.')));
      s.onerror = () => reject(new Error('No se pudo cargar Stripe.js. Verifica tu conexión a Internet.'));
      document.head.appendChild(s);
    });
    return stripeLoaderPromise;
  }

  function esc(v) {
    return String(v ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function formatMxn(amount) {
    return '$' + Number(amount || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' MXN';
  }

  function translateStripeError(err) {
    const code = err?.decline_code || err?.code || '';
    const map = {
      card_declined: 'Tu tarjeta fue rechazada por el banco emisor. Si estás en modo prueba usa 4242 4242 4242 4242.',
      authentication_required: 'Tu banco requiere verificar esta operación con 3D Secure. Completa la verificación en tu app bancaria e intenta de nuevo.',
      insufficient_funds: 'Fondos insuficientes en la tarjeta.',
      expired_card: 'La tarjeta está vencida.',
      incorrect_cvc: 'El código de seguridad (CVC) es incorrecto.',
      incorrect_number: 'El número de tarjeta es inválido.',
      card_velocity_exceeded: 'Se excedió el límite de intentos permitido por tu banco. Intenta más tarde o usa otra tarjeta.',
      do_not_honor: 'Tu banco rechazó el cargo por seguridad. Autoriza compras en línea en tu app bancaria o intenta con otra tarjeta.',
      fraudulent: 'La transacción fue bloqueada por protección antifraude.',
      lost_card: 'La tarjeta fue rechazada por el banco emisor.',
      stolen_card: 'La tarjeta fue rechazada por el banco emisor.',
      try_again_later: 'Tu banco no respondió a tiempo. Intenta nuevamente en unos segundos.',
      processing_error: 'Error temporal procesando el pago. Intenta nuevamente.'
    };
    return map[code] || err?.message || 'No se pudo procesar el pago. Verifica los datos de tu tarjeta.';
  }

  async function pollPaymentConfirmation(intentId, maxAttempts = 10) {
    for (let i = 0; i < maxAttempts; i++) {
      const status = await window.HeylexAPI.getCheckoutStatus(intentId);
      if (status.status === 'pagado') return status;
      if (status.status === 'fallido') throw new Error('El pago fue rechazado por el banco emisor.');
      await new Promise(r => setTimeout(r, 1200));
    }
    return await window.HeylexAPI.getCheckoutStatus(intentId);
  }

  function removeExistingModal() {
    document.getElementById('heylex-native-pay-overlay')?.remove();
  }

  async function openPaymentModal({ type, cuotaId, communityId, planId, onSuccess }) {
    removeExistingModal();

    const overlay = document.createElement('div');
    overlay.id = 'heylex-native-pay-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;z-index:9999;background:rgba(0,21,42,0.72);backdrop-filter:blur(4px);display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto;';

    overlay.innerHTML = `
      <div id="heylex-native-pay-card" style="width:100%;max-width:480px;background:#ffffff;border-radius:18px;box-shadow:0 25px 60px rgba(0,0,0,0.35);overflow:hidden;font-family:'Montserrat',system-ui,-apple-system,sans-serif;margin:auto;">
        <div style="background:linear-gradient(135deg,#002546 0%,#003b6f 100%);color:#ffffff;padding:18px 22px;display:flex;align-items:center;justify-content:space-between;gap:12px;">
          <div style="display:flex;align-items:center;gap:10px;min-width:0;">
            <div style="width:36px;height:36px;border-radius:10px;background:rgba(212,240,52,0.18);border:1px solid rgba(212,240,52,0.45);display:flex;align-items:center;justify-content:center;font-weight:900;color:#d4f034;font-size:13px;flex-shrink:0;">HLX</div>
            <div style="min-width:0;">
              <div style="font-size:14px;font-weight:800;letter-spacing:-0.01em;">Pago Seguro HEYLEX</div>
              <div style="font-size:10px;color:#cbd5e1;display:flex;align-items:center;gap:4px;">
                <span>🔒 PCI-DSS Nivel 1 · 3D Secure 2 (Stripe)</span>
              </div>
            </div>
          </div>
          <button type="button" id="hlx-pay-close-btn" aria-label="Cerrar" style="width:32px;height:32px;border-radius:999px;border:none;background:rgba(255,255,255,0.14);color:#ffffff;font-size:16px;cursor:pointer;display:flex;align-items:center;justify-content:center;">✕</button>
        </div>

        <div id="hlx-pay-body" style="padding:20px 22px;">
          <div style="text-align:center;padding:32px 12px;color:#475569;font-size:13px;">
            <div style="font-weight:700;color:#002546;margin-bottom:6px;">Preparando tu pago seguro...</div>
            <div style="font-size:11px;">Validando concepto y monto oficial en servidor</div>
          </div>
        </div>
      </div>
    `;

    document.body.appendChild(overlay);

    let locked = false;
    const closeModal = () => {
      if (locked) return;
      overlay.remove();
    };
    overlay.querySelector('#hlx-pay-close-btn').addEventListener('click', closeModal);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) closeModal(); });

    const bodyEl = overlay.querySelector('#hlx-pay-body');

    try {
      const intent = await window.HeylexAPI.createPaymentIntent({ type, cuotaId, communityId, planId });
      const amountLabel = formatMxn(intent.amount);
      const isSandbox = intent.provider === 'sandbox';
      const isLiveStripe = !isSandbox && String(intent.publishableKey || '').startsWith('pk_live_');
      const modeBadge = isSandbox
        ? '<span style="padding:2px 8px;border-radius:999px;background:#fef08a;color:#854d0e;font-size:9px;font-weight:800;text-transform:uppercase;">Sandbox Local</span>'
        : (isLiveStripe
          ? '<span style="padding:2px 8px;border-radius:999px;background:#dcfce7;color:#166534;font-size:9px;font-weight:800;text-transform:uppercase;">Stripe · En Vivo</span>'
          : '<span style="padding:2px 8px;border-radius:999px;background:#dbeafe;color:#1e40af;font-size:9px;font-weight:800;text-transform:uppercase;">Stripe · Prueba</span>');

      bodyEl.innerHTML = `
        <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;margin-bottom:16px;">
          <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:10px;">
            <div style="min-width:0;">
              <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:4px;">
                <span style="font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:0.06em;color:#0f766e;">
                  ${intent.type === 'licencia' ? 'Licencia SaaS del Fraccionamiento' : 'Cuota Condominal Individual'}
                </span>
                ${modeBadge}
              </div>
              <div style="font-size:13px;font-weight:800;color:#002546;line-height:1.3;">${esc(intent.title)}</div>
              <div style="font-size:11px;color:#64748b;margin-top:3px;">${esc(intent.description)}</div>
            </div>
            <div style="text-align:right;flex-shrink:0;">
              <div style="font-size:10px;color:#64748b;font-weight:700;">TOTAL</div>
              <div style="font-size:18px;font-weight:900;color:#002546;white-space:nowrap;">${amountLabel}</div>
            </div>
          </div>
          ${isSandbox ? `
            <div style="margin-top:10px;padding:7px 10px;border-radius:8px;background:#fefce8;border:1px solid #fde047;color:#854d0e;font-size:10.5px;">
              <strong>Modo Prueba Local (Sandbox):</strong> Usa la tarjeta <code>4242 4242 4242 4242</code> para simular pago aprobado o <code>4000 0000 0000 0002</code> para simular rechazo.
            </div>
          ` : ''}
        </div>

        <form id="hlx-pay-form">
          <div id="hlx-payment-element" style="margin-bottom:14px;"></div>

          <div id="hlx-pay-error" style="display:none;margin-bottom:12px;padding:10px 12px;border-radius:10px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:11.5px;font-weight:600;"></div>

          <div style="display:flex;gap:10px;align-items:center;">
            <button type="button" id="hlx-pay-cancel-btn" style="height:44px;padding:0 16px;border-radius:11px;border:1px solid #cbd5e1;background:#ffffff;color:#334155;font-size:12px;font-weight:700;cursor:pointer;">Cancelar</button>
            <button type="submit" id="hlx-pay-submit-btn" style="flex:1;height:44px;border-radius:11px;border:none;background:#059669;color:#ffffff;font-size:13px;font-weight:800;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:6px;box-shadow:0 4px 12px rgba(5,150,105,0.28);">
              <span>Pagar ${amountLabel}</span>
            </button>
          </div>
        </form>

        <div style="margin-top:12px;text-align:center;font-size:10px;color:#94a3b8;">
          Protegido con <strong>3D Secure 2</strong> y <strong>Stripe Radar</strong> · HEYLEX nunca almacena datos de tu tarjeta.
        </div>
      `;

      bodyEl.querySelector('#hlx-pay-cancel-btn').addEventListener('click', closeModal);
      const errEl = bodyEl.querySelector('#hlx-pay-error');
      const submitBtn = bodyEl.querySelector('#hlx-pay-submit-btn');
      const formEl = bodyEl.querySelector('#hlx-pay-form');
      const mountEl = bodyEl.querySelector('#hlx-payment-element');

      const showError = (msg) => {
        errEl.textContent = msg;
        errEl.style.display = 'block';
      };

      const renderSuccess = (statusData) => {
        locked = false;
        const detailLine = statusData.folio
          ? `Folio de recibo oficial: <strong>${esc(statusData.folio)}</strong>`
          : (statusData.licenseValidUntil
            ? `Nueva vigencia de licencia: <strong>${esc(statusData.licenseValidUntil)}</strong>`
            : 'Tu cuenta y accesos han sido actualizados al instante.');

        bodyEl.innerHTML = `
          <div style="text-align:center;padding:18px 8px 8px;">
            <div style="width:58px;height:58px;border-radius:999px;background:#dcfce7;color:#15803d;font-size:30px;font-weight:900;display:flex;align-items:center;justify-content:center;margin:0 auto 14px;">✓</div>
            <div style="font-size:17px;font-weight:900;color:#002546;margin-bottom:6px;">¡Pago Confirmado!</div>
            <div style="font-size:12.5px;color:#475569;margin-bottom:14px;">${esc(intent.title)}</div>
            <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:12px;padding:12px 14px;margin-bottom:18px;font-size:12px;color:#166534;">
              <div style="font-size:16px;font-weight:900;margin-bottom:4px;">${amountLabel}</div>
              <div>${detailLine}</div>
            </div>
            <button type="button" id="hlx-pay-done-btn" style="width:100%;height:44px;border-radius:11px;border:none;background:#002546;color:#d4f034;font-size:13px;font-weight:800;cursor:pointer;text-transform:uppercase;letter-spacing:0.04em;">
              Continuar
            </button>
          </div>
        `;
        bodyEl.querySelector('#hlx-pay-done-btn').addEventListener('click', () => {
          overlay.remove();
          if (typeof onSuccess === 'function') onSuccess(statusData);
        });
      };

      if (isSandbox) {
        mountEl.innerHTML = `
          <div style="display:flex;flex-direction:column;gap:10px;">
            <div>
              <label style="display:block;font-size:10.5px;font-weight:700;color:#334155;margin-bottom:4px;text-transform:uppercase;">Número de tarjeta (Prueba)</label>
              <input id="hlx-sb-card" type="text" value="4242 4242 4242 4242" maxlength="19" required
                style="width:100%;height:40px;padding:0 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:13px;font-family:Consolas,monospace;box-sizing:border-box;">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
              <div>
                <label style="display:block;font-size:10.5px;font-weight:700;color:#334155;margin-bottom:4px;text-transform:uppercase;">Vencimiento</label>
                <input id="hlx-sb-exp" type="text" value="12/28" maxlength="5" required
                  style="width:100%;height:40px;padding:0 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:13px;font-family:Consolas,monospace;box-sizing:border-box;">
              </div>
              <div>
                <label style="display:block;font-size:10.5px;font-weight:700;color:#334155;margin-bottom:4px;text-transform:uppercase;">CVC</label>
                <input id="hlx-sb-cvc" type="text" value="123" maxlength="4" required
                  style="width:100%;height:40px;padding:0 12px;border:1px solid #cbd5e1;border-radius:10px;font-size:13px;font-family:Consolas,monospace;box-sizing:border-box;">
              </div>
            </div>
          </div>
        `;

        formEl.addEventListener('submit', async (ev) => {
          ev.preventDefault();
          errEl.style.display = 'none';
          const digits = (bodyEl.querySelector('#hlx-sb-card')?.value || '').replace(/\s+/g, '');
          if (digits !== '4242424242424242') {
            showError('Tu tarjeta fue rechazada. En modo prueba usa 4242 4242 4242 4242.');
            return;
          }
          locked = true;
          submitBtn.disabled = true;
          submitBtn.textContent = 'Procesando pago...';
          try {
            await window.HeylexAPI.sandboxConfirmCheckout(intent.intentId);
            const status = await window.HeylexAPI.getCheckoutStatus(intent.intentId);
            renderSuccess(status);
          } catch (err) {
            locked = false;
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<span>Pagar ${amountLabel}</span>`;
            showError(err.message);
          }
        });
        return;
      }

      // Modo Stripe Payment Element real (iframe seguro estilizado con colores HEYLEX)
      const StripeCtor = await loadStripeJs();
      const stripe = StripeCtor(intent.publishableKey, { locale: 'es-419' });
      const elements = stripe.elements({
        clientSecret: intent.clientSecret,
        appearance: {
          theme: 'stripe',
          variables: {
            colorPrimary: '#002546',
            colorBackground: '#ffffff',
            colorText: '#1e293b',
            colorDanger: '#b91c1c',
            fontFamily: 'Montserrat, system-ui, sans-serif',
            borderRadius: '10px',
            spacingUnit: '4px'
          }
        }
      });

      const paymentElement = elements.create('payment', {
        layout: 'tabs',
        defaultValues: { billingDetails: { email: intent.customerEmail || '' } }
      });
      paymentElement.mount('#hlx-payment-element');

      formEl.addEventListener('submit', async (ev) => {
        ev.preventDefault();
        errEl.style.display = 'none';
        locked = true;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Procesando pago...';

        try {
          const { error, paymentIntent } = await stripe.confirmPayment({
            elements,
            redirect: 'if_required',
            confirmParams: {
              return_url: window.location.origin + window.location.pathname + '?payment=success&session_id=' + encodeURIComponent(intent.intentId)
            }
          });

          if (error) {
            locked = false;
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<span>Pagar ${amountLabel}</span>`;
            showError(translateStripeError(error));
            return;
          }

          if (paymentIntent && paymentIntent.status === 'succeeded') {
            submitBtn.textContent = 'Confirmando recibo...';
            const status = await pollPaymentConfirmation(intent.intentId);
            renderSuccess(status);
          } else {
            locked = false;
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<span>Pagar ${amountLabel}</span>`;
            showError('El pago quedó pendiente de confirmación. Revisa tu estado de cuenta en unos instantes.');
          }
        } catch (err) {
          locked = false;
          submitBtn.disabled = false;
          submitBtn.innerHTML = `<span>Pagar ${amountLabel}</span>`;
          showError(err.message || 'Error inesperado al confirmar el pago.');
        }
      });
    } catch (err) {
      bodyEl.innerHTML = `
        <div style="text-align:center;padding:18px 8px;">
          <div style="font-size:15px;font-weight:800;color:#b91c1c;margin-bottom:8px;">No se pudo iniciar el pago</div>
          <div style="font-size:12px;color:#475569;margin-bottom:16px;">${esc(err.message)}</div>
          <button type="button" id="hlx-pay-err-close" style="height:40px;padding:0 20px;border-radius:10px;border:none;background:#002546;color:#ffffff;font-size:12px;font-weight:700;cursor:pointer;">Cerrar</button>
        </div>
      `;
      bodyEl.querySelector('#hlx-pay-err-close').addEventListener('click', closeModal);
    }
  }

  // Conciliación automática tras retorno de reto bancario 3D Secure 2 con redirección
  async function handleThreeDSRedirectReturn() {
    const params = new URLSearchParams(window.location.search);
    const payState = params.get('payment');
    const piId = params.get('payment_intent') || params.get('session_id');
    if (payState !== 'success' || !piId || !window.HeylexAPI?.getCheckoutStatus) return;
    const session = window.HeylexAPI.getCurrentSession?.();
    if (!session?.token) return;

    try {
      const status = await pollPaymentConfirmation(piId, 8);
      if (status && status.status === 'pagado') {
        const cleanUrl = window.location.origin + window.location.pathname;
        window.history.replaceState({}, document.title, cleanUrl);
        if (window.HeylexUI?.alert) {
          window.HeylexUI.alert({
            title: 'Pago 3D Secure Confirmado',
            message: status.folio
              ? `Tu pago fue verificado por el banco y liquidado con folio ${status.folio}.`
              : 'Tu pago fue verificado por el banco y aplicado correctamente.',
            type: 'success'
          });
        }
      }
    } catch (_) {}
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', handleThreeDSRedirectReturn);
  } else {
    handleThreeDSRedirectReturn();
  }

  window.HeylexPay = { open: openPaymentModal };
})();
