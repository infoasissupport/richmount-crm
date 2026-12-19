<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Zoho Books API Credentials & Configuration
    |--------------------------------------------------------------------------
    |
    | Rich Mount ERP connects to Zoho Books for two-way synchronization:
    | - Project creation & budget allocation
    | - Customer contact details
    | - Tax Invoices (with 5% UAE VAT & item lines)
    | - Site Petty Cash and Card Expenses
    | - Customer Payments
    |
    */

    'client_id' => env('ZOHO_CLIENT_ID', '1000.DEMO_CLIENT_ID'),
    'client_secret' => env('ZOHO_CLIENT_SECRET', 'demo_client_secret_xyz123'),
    'refresh_token' => env('ZOHO_REFRESH_TOKEN', '1000.demo_refresh_token_abc789'),
    'organization_id' => env('ZOHO_ORGANIZATION_ID', '849201938'),

    'accounts_url' => env('ZOHO_ACCOUNTS_URL', 'https://accounts.zoho.com'),
    'accounts_servers' => [
        'https://accounts.zoho.ae' => 'UAE (accounts.zoho.ae)',
        'https://accounts.zoho.com' => 'US / Global (accounts.zoho.com)',
        'https://accounts.zoho.in' => 'India (accounts.zoho.in)',
        'https://accounts.zoho.eu' => 'Europe (accounts.zoho.eu)',
        'https://accounts.zoho.sa' => 'Saudi Arabia (accounts.zoho.sa)',
        'https://accounts.zoho.com.au' => 'Australia (accounts.zoho.com.au)',
        'https://accounts.zoho.uk' => 'United Kingdom (accounts.zoho.uk)',
        'https://accounts.zoho.jp' => 'Japan (accounts.zoho.jp)',
        'https://accounts.zohocloud.ca' => 'Canada (accounts.zohocloud.ca)',
    ],
    'api_url' => env('ZOHO_API_URL', 'https://www.zohoapis.com/books/v3'),
    'redirect_uri' => env('ZOHO_REDIRECT_URI'),
    'scope' => env('ZOHO_SCOPE', 'ZohoBooks.fullaccess.all'),

    /*
    |--------------------------------------------------------------------------
    | Mock Driver
    |--------------------------------------------------------------------------
    |
    | Set to true for local testing, demo mode, or when offline.
    | When true, the integration layer simulates realistic Zoho Books API
    | responses with generated Zoho IDs without performing outbound HTTP calls.
    |
    */
    'mock_driver' => env('ZOHO_MOCK_DRIVER', true),
];
