<?php
// AM245 Hostinger binding remains disabled until actual company scope and
// customer WhatsApp consent are verified on staging.
return [
    'verified_single_company_scope' => false,
    // Only a reviewed customer consent timestamp may enable invitations.
    // Never treat the operator's checkbox as independent customer opt-in.
    'verified_customer_opt_in_column' => null,
    // Audited opt-in/out events; keep disabled until scope and consent migration reviewed.
    'verified_whatsapp_consent_source' => null,
    // Official customer-supplied Assam Motors Google review link.
    'google_review_url' => 'https://g.page/r/CSUdSCxd1GDTEBM/review',
    // Google Business Profile API credentials stay in STAGING .env only.
    'google_reviews_account_id' => env('AM245_GBP_ACCOUNT_ID'),
    'google_reviews_location_id' => env('AM245_GBP_LOCATION_ID'),
    'google_reviews_client_id' => env('AM245_GBP_CLIENT_ID'),
    'google_reviews_client_secret' => env('AM245_GBP_CLIENT_SECRET'),
    'google_reviews_refresh_token' => env('AM245_GBP_REFRESH_TOKEN'),
];
