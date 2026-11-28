<?php

/**
 * Grupos del menú de navegación, pensados por tarea (de lo diario a lo ocasional). Cada pantalla con CRUD en
 * routes/web.php (`admin.screens.*`) debe aparecer aquí, salvo vistas de solo detalle (`exclude_from_nav` en
 * config/admin_screens.php). Los accesos especiales («Permisos por rol», «Parámetros del sistema», «Pulse»,
 * «Menú del panel»…) se colocan según `MenuStructure::SPECIALS[...]['group']`.
 *
 * Un grupo sin ninguna pantalla permitida para la persona no se muestra: un cajero de localidad ve casi solo «Operación».
 */
return [
    [
        'key' => 'operation',
        'icon' => 'queue-list',
        'label' => 'Operación',
        'screens' => ['coupon-cash-close', 'coupon-location-transactions', 'coupon-security-alerts', 'coupon-adjustments', 'coupon-replacements'],
    ],
    [
        'key' => 'coupons',
        'icon' => 'gift',
        'label' => 'Cupones',
        'screens' => ['customers', 'coupon-batches', 'coupon-activations', 'coupons', 'coupon-barcodes', 'topup-rules', 'coupon-prefixes'],
    ],
    [
        'key' => 'reports',
        'icon' => 'chart-bar',
        'label' => 'Reportes',
        'screens' => ['coupon-reports', 'coupon-batch-report', 'coupon-customer-report'],
    ],
    [
        'key' => 'infra',
        'icon' => 'building-office-2',
        'label' => 'Localidades y equipos',
        'screens' => ['locations', 'devices', 'licenses', 'android-users'],
    ],
    [
        'key' => 'access',
        'icon' => 'lock-closed',
        'label' => 'Accesos',
        'screens' => ['admin-users', 'roles'],
    ],
    [
        'key' => 'system',
        'icon' => 'wrench-screwdriver',
        'label' => 'Sistema',
        'screens' => ['audit-log', 'coupon-audit-logs', 'api-request-logs'],
    ],
];
