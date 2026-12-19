<?php

namespace Polirium\Core\UI\Support;

use Illuminate\Support\HtmlString;
use Livewire\Mechanisms\FrontendAssets\FrontendAssets;

class AssetVersion
{
    public static function clientVersion(): string
    {
        $files = [
            __FILE__,
            base_path('platform/core/ui/resources/views/base/base.blade.php'),
            base_path('platform/core/ui/resources/views/components/forms/autocomplete.blade.php'),
            resource_path('views/system/client-version.blade.php'),
            base_path('vendor/livewire/livewire/dist/manifest.json'),
            public_path('vendor/polirium/core/ui/libs/inputmask/jquery.inputmask.min.js'),
        ];
        $assets = config('core.ui.assets', []);
        array_walk_recursive($assets, function ($path) use (&$files) {
            if (is_string($path)) {
                $files[] = public_path('vendor/polirium/' . ltrim($path, '/'));
            }
        });
        $files = array_merge($files, glob(base_path('platform/modules/product/resources/views/payment/*.blade.php')) ?: []);
        $hashes = [];
        foreach (array_unique($files) as $file) {
            if (is_file($file) && is_readable($file)) {
                $hashes[] = hash_file('sha256', $file);
            }
        }

        return substr(hash('sha256', implode('|', $hashes)), 0, 20);
    }

    public static function url(string $path): string
    {
        $file = parse_url($path, PHP_URL_PATH);

        return self::forFile(asset($path), public_path(ltrim($file, '/')));
    }

    public static function forFile(string $url, string $file): string
    {
        if (! is_file($file) || ! is_readable($file)) {
            return $url;
        }

        $hash = hash_file('sha256', $file);
        if ($hash === false) {
            return $url;
        }

        [$url, $fragment] = array_pad(explode('#', $url, 2), 2, null);
        $url = preg_replace('/([?&])v=[^&]*(&|$)/', '$1', $url);
        $url = rtrim($url, '?&');
        $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . substr($hash, 0, 16);
        // The redirect token also survives concurrent heartbeat requests that
        // may finish with an older copy of the session.
        $epoch = request()->query('_client_refresh')
            ?? (request()->hasSession() ? request()->session()->get('client.asset_epoch') : null);
        if (is_string($epoch) && preg_match('/^[a-f0-9-]{36}$/D', $epoch)) {
            $url = rtrim(preg_replace('/([?&])r=[^&]*(&|$)/', '$1', $url), '?&');
            $url .= (str_contains($url, '?') ? '&' : '?') . 'r=' . $epoch;
        }

        return $url . ($fragment !== null ? '#' . $fragment : '');
    }

    public static function livewireScripts(): HtmlString
    {
        $csp = app('livewire')->isCspSafe() ? '.csp' : '';
        $min = config('app.debug') ? '' : '.min';
        $name = "livewire{$csp}{$min}.js";
        $file = public_path('vendor/livewire/' . $name);
        if (! is_file(public_path('vendor/livewire/manifest.json'))) {
            $file = base_path('vendor/livewire/livewire/dist/' . $name);
        }

        $html = preg_replace_callback('/(<script\b[^>]*\ssrc=")([^"]+)(")/i', function ($match) use ($file) {
            $url = html_entity_decode($match[2], ENT_QUOTES, 'UTF-8');

            return $match[1] . e(self::forFile($url, $file)) . $match[3];
        }, FrontendAssets::scripts());

        return new HtmlString($html);
    }
}
