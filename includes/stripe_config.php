<?php
// Stripe API Keys — replace with your actual keys from https://dashboard.stripe.com/apikeys
// ── LOCAL (test) keys ──
// define('STRIPE_PUBLISHABLE_KEY', 'pk_test_51SdIba6uAboQ1xVgUusItUzxrG0s74eKTUkhDr4EhRv73HJB1EsYjATzqF9yvzvsjDsc8TWhD1uAIPjm5V9MB7Gy00klwUwF3s');
// define('STRIPE_SECRET_KEY',      'sk_test_51SdIba6uAboQ1xVgquGonhbIGMH6fCzI8YguGIs667VLxGzUHguMbGkAeblnYUO7zHvpwtj6d9axCyFsXTR0vPFN00otOhUIy5');
// define('STRIPE_WEBHOOK_SECRET',  'whsec_XXXXXXXXXXXXXXXXXXXXXXXX');
// define('APP_BASE_URL', 'http://localhost/assessment/enrollmentpublic');

// ── LIVE keys ──
define('STRIPE_PUBLISHABLE_KEY', 'YOUR_LIVE_STRIPE_PUBLISHABLE_KEY');   // pk_live_...
define('STRIPE_SECRET_KEY',      'YOUR_LIVE_STRIPE_SECRET_KEY');         // sk_live_...
define('STRIPE_WEBHOOK_SECRET',  'whsec_XXXXXXXXXXXXXXXXXXXXXXXX');      // optional

// Base URL of this app (no trailing slash)
define('APP_BASE_URL', 'https://api.yocrazy.in');
