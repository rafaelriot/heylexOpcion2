<?php
// backend/config/env.example.php
// Copia este archivo como env.local.php (desarrollo local) o como ../heylex.env.php
// (un nivel arriba de public_html en Hostinger para que Git Deploy nunca lo borre).
// En Hostinger: ajusta DB_HOST ('localhost'), DB_NAME ('u980038333_heylex'), DB_USER, DB_PASS
// y una clave HEYLEX_JWT_SECRET de al menos 32 caracteres.
// Las variables de entorno reales del servidor tienen prioridad sobre este archivo.
return [
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => 'seteinc_app',
    'DB_USER' => 'root',
    'DB_PASS' => '',

    // Secreto para firmar los JWT. OBLIGATORIO (mínimo 32 caracteres). Genera uno con:
    //   php -r "echo bin2hex(random_bytes(32));"
    'HEYLEX_JWT_SECRET' => 'cambia-esto-por-un-secreto-aleatorio-de-64-caracteres',

    // Vigencia del token en segundos (por defecto 30 días)
    'HEYLEX_JWT_TTL' => '2592000',

    // Pasarela de pagos (Stripe Payment Element o 'sandbox' para pruebas locales sin llaves)
    'PAYMENT_PROVIDER'       => 'stripe',
    'STRIPE_PUBLISHABLE_KEY' => 'pk_test_reemplaza_con_tu_llave_publicable',
    'STRIPE_SECRET_KEY'      => 'sk_test_reemplaza_con_tu_llave_secreta',
    'STRIPE_WEBHOOK_SECRET'  => 'whsec_reemplaza_con_tu_secreto_webhook',
    'APP_PUBLIC_URL'         => 'http://localhost/heylexOpcion2',

    // Notificaciones SMTP (Opcional — si SMTP_HOST queda vacío, solo registra alertas in-app sin fallar)
    // Ejemplo Hostinger: smtp.hostinger.com | puerto 465 (ssl) o 587 (tls)
    'SMTP_HOST'        => '',
    'SMTP_PORT'        => '587',
    'SMTP_SECURE'      => 'tls', // 'tls' (STARTTLS 587), 'ssl' (SMTPS 465), o 'none'
    'SMTP_USER'        => '',
    'SMTP_PASS'        => '',
    'SMTP_FROM_EMAIL'  => 'no-reply@heylex.mx',
    'SMTP_FROM_NAME'   => 'HEYLEX Residencial',
    'SMTP_ADMIN_EMAIL' => '', // Correo para recibir alertas de nuevos Leads B2B

    // Secreto para ejecutar cron_monthly_cuotas.php por HTTP (opcional; por CLI no es necesario)
    'CRON_SECRET'      => 'cambia-esto-por-un-token-cron-seguro',
];

