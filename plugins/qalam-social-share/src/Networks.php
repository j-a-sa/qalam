<?php

namespace QalamSocialShare;

final class Networks
{
    public const ALL = [
        'whatsapp' => ['name' => 'WhatsApp', 'color' => '#25D366', 'icon' => 'M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2zm5.3 14.1c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.3-.7-2.8-1.1-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.3-.3.6-.3.8-.3h.6c.2 0 .4 0 .6.5l.8 2c.1.2.1.3 0 .5l-.4.6-.4.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.6 2 1.1 1 2 1.3 2.3 1.4.3.2.5.1.6 0l.9-1c.2-.3.4-.2.6-.1l1.9.9c.3.1.5.2.5.3.1.2.1.6-.1 1.1z'],
        'x' => ['name' => 'X', 'color' => '#000000', 'icon' => 'M17.8 3h3.1l-6.8 7.7L22 21h-6.2l-4.9-6.3L5.3 21H2.2l7.3-8.3L2 3h6.4l4.4 5.8zm-1.1 16.2h1.7L7.4 4.7H5.6z'],
        'telegram' => ['name' => 'Telegram', 'color' => '#229ED9', 'icon' => 'M21.9 4.3 18.7 19.4c-.2 1-.9 1.3-1.8.8l-4.9-3.6-2.4 2.3c-.3.3-.5.5-1 .5l.4-5 9.1-8.2c.4-.4-.1-.6-.6-.2L6.3 13.1l-4.8-1.5c-1-.3-1.1-1 .2-1.5L20.5 2.9c.9-.3 1.6.2 1.4 1.4z'],
        'linkedin' => ['name' => 'LinkedIn', 'color' => '#0A66C2', 'icon' => 'M4.98 3.5a2.5 2.5 0 1 1 0 5 2.5 2.5 0 0 1 0-5zM3 9.5h4V21H3zM9.5 9.5h3.8v1.6h.1c.5-1 1.8-2 3.8-2 4 0 4.8 2.6 4.8 6.1V21h-4v-5.1c0-1.2 0-2.8-1.7-2.8s-2 1.3-2 2.7V21h-4z'],
        'facebook' => ['name' => 'Facebook', 'color' => '#1877F2', 'icon' => 'M14 8.5V6.6c0-.9.6-1.1 1-1.1h2.6V2h-3.6c-4 0-4.9 3-4.9 4.9v1.6H6.8V12h2.3v10H14V12h3.3l.5-3.5z'],
        'snapchat' => ['name' => 'Snapchat', 'color' => '#FFFC00', 'icon' => 'M12 2c3 0 5.4 2.3 5.4 5.6v2.2l1.4-.5c.6 0 1 .4.9.9-.1.6-1.6 1-2 1.2.3 1.6 2.3 3.6 3.9 4 .4.1.4.6.1.8-.5.4-1.9.7-2.4.8-.2.4-.1 1-.7 1-.6 0-1.4-.4-2.6 0-1.3.4-2.1 2-4 2s-2.7-1.6-4-2c-1.2-.4-2 0-2.6 0-.6 0-.5-.6-.7-1-.5-.1-1.9-.4-2.4-.8-.3-.2-.3-.7.1-.8 1.6-.4 3.6-2.4 3.9-4-.4-.2-1.9-.6-2-1.2-.1-.5.3-.9.9-.9l1.4.5V7.6C6.6 4.3 9 2 12 2z'],
        'email' => ['name' => 'Email', 'color' => '#6B7280', 'icon' => 'M3 5h18a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zm9 7.3L4.4 7H4v.6l8 5.7 8-5.7V7h-.4z'],
        'copy' => ['name' => 'Copy', 'color' => '#374151', 'icon' => 'M9 3h10a2 2 0 0 1 2 2v12h-2V5H9zM5 7h10a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zm0 2v10h10V9z'],
    ];

    public static function selected(string $setting): array
    {
        $keys = array_values(array_unique(array_filter(array_map(fn ($k) => strtolower(trim($k)), explode(',', $setting)), fn ($k) => isset(self::ALL[$k]))));

        return $keys !== [] ? $keys : ['whatsapp', 'x', 'telegram', 'linkedin', 'facebook', 'copy'];
    }

    public static function url(string $network, string $url, string $title, string $via = ''): ?string
    {
        $u = rawurlencode($url);
        $t = rawurlencode($title);

        return match ($network) {
            'whatsapp' => 'https://wa.me/?text='.rawurlencode($title.' '.$url),
            'x' => 'https://x.com/intent/post?text='.$t.'&url='.$u.($via !== '' ? '&via='.rawurlencode($via) : ''),
            'telegram' => 'https://t.me/share/url?url='.$u.'&text='.$t,
            'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url='.$u,
            'facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.$u,
            'snapchat' => 'https://www.snapchat.com/scan?attachmentUrl='.$u,
            'email' => 'mailto:?subject='.$t.'&body='.rawurlencode($title."\n".$url),
            default => null,
        };
    }
}
