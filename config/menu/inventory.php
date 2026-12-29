<?php

return [
    'title' => 'Inventory',
    'items' => [
        ['label' => 'Items', 'route' => 'inventory.items.index', 'permission' => 'items.view'],
        ['label' => 'Categories', 'route' => 'inventory.categories.index', 'permission' => 'categories.view'],
        ['label' => 'Stock', 'route' => 'inventory.stock.index', 'permission' => 'stock.view'],
        ['label' => 'Stock requests', 'route' => 'inventory.stock-requests.index', 'permission' => 'stock_requests.view'],
        ['label' => 'Transfers', 'route' => 'inventory.transfers.index', 'permission' => 'transfers.view'],
        ['label' => 'Assets', 'route' => 'inventory.assets.index', 'permission' => 'assets.view'],
        ['label' => 'QR codes', 'route' => 'inventory.qr-codes.index', 'permission' => 'qr_codes.view'],
        ['label' => 'Inventory reports', 'route' => 'inventory.reports.index', 'permission' => 'inventory_reports.view'],
    ],
];
