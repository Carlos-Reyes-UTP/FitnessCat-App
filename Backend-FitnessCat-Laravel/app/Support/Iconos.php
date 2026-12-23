<?php

namespace App\Support;

/**
 * Traducción de nombres de icono de la aplicación a glifos de Material Symbols.
 */
final class Iconos
{
    private const MAPA = [
        'home' => 'dashboard',
        'users' => 'group',
        'tag' => 'sell',
        'card' => 'card_membership',
        'qr' => 'qr_code_scanner',
        'cart' => 'point_of_sale',
        'receipt' => 'receipt_long',
        'cash' => 'payments',
        'box' => 'inventory_2',
        'chart' => 'analytics',
        'shield' => 'admin_panel_settings',
        'building' => 'storefront',
        'star' => 'workspace_premium',
        'menu' => 'menu',
        'sun' => 'light_mode',
        'moon' => 'dark_mode',
        'close' => 'close',
        'search' => 'search',
        'check' => 'check_circle',
        'error' => 'cancel',
        'warning' => 'warning',
        'user' => 'person',
        'logout' => 'logout',
        'swap' => 'swap_horiz',
        'arrow_right' => 'arrow_forward',
        'arrow_left' => 'arrow_back',
        'plus' => 'add',
        'location' => 'location_on',
        'edit' => 'edit',
        'delete' => 'delete',
        'bolt' => 'bolt',
        'calendar' => 'calendar_month',
        'schedule' => 'schedule',
        'mail' => 'mail',
        'refresh' => 'refresh',
        'history' => 'history',
        'send' => 'send',
    ];

    public static function glifo(string $nombre): string
    {
        return self::MAPA[$nombre] ?? $nombre;
    }
}
