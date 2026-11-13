<?php

return [
    // Add report cards here; inactive reports are omitted and permissions are checked per user.
    'catalog' => [
        'trafico-pagina' => [
            'active' => true,
            'title' => 'Reporte de tráfico de página',
            'description' => 'Usuarios, canales, ciudades y páginas visitadas en las propiedades GA4 de los clientes elegidos.',
            'permission' => 'leadsya.reportes_trafico_pagina.ver',
            'icon' => 'traffic',
        ],
        'google-ads' => [
            'active' => true,
            'title' => 'Reporte Google Ads',
            'description' => 'Conversiones, inversión, campañas, palabras clave, ubicaciones y tipos de conversión de Google Ads.',
            'permission' => 'leadsya.reportes_google_ads.ver',
            'icon' => 'insights',
        ],
        'meta-ads' => [
            'active' => true,
            'title' => 'Reporte Meta Ads',
            'description' => 'Inversión, acciones, campañas, conjuntos y anuncios de Meta Ads con desglose diario.',
            'permission' => 'leadsya.reportes_meta_ads.ver',
            'icon' => 'insights',
        ],
        'meta-ads-mensual' => [
            'active' => true,
            'title' => 'META ADS MES A MES',
            'description' => 'Leads, inversión y desempeño mensual por campaña, conjunto de anuncios y anuncio.',
            'permission' => 'leadsya.reportes_meta_ads.ver',
            'icon' => 'insights',
        ],
        'google-ads-mensual' => [
            'active' => true,
            'title' => 'GOOGLE ADS MES A MES',
            'description' => 'Compara conversiones e inversión mensual con el año anterior y filtra campañas y palabras clave.',
            'permission' => 'leadsya.reportes_google_ads.ver',
            'icon' => 'insights',
        ],
        'presupuesto-inversion-general' => [
            'active' => true,
            'title' => 'PRESUPUESTO E INVERSIÓN general',
            'description' => 'Compara presupuestos mensuales con inversión de Meta y Google Ads.',
            'permission' => 'leadsya.reportes_inversion_general.ver',
            'icon' => 'insights',
        ],
        'presupuesto-inversion-cliente' => [
            'active' => true,
            'title' => 'PRESUPUESTO E INVERSIÓN por cliente',
            'description' => 'Desglosa presupuesto e inversión por cliente e identifica cuentas compartidas.',
            'permission' => 'leadsya.reportes_inversion_cliente.ver',
            'icon' => 'users',
        ],
    ],
];
