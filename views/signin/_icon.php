<?php
/**
 * A small line icon for the sign-in cards.
 *
 * @var string $name gift | sword | star | key | calendar | bot | twitch | code | flip
 */
$paths = [
    'gift'     => 'M20 12v9H4v-9M2 7h20v5H2zM12 21V7M12 7H7.5a2.5 2.5 0 1 1 0-5C11 2 12 7 12 7zM12 7h4.5a2.5 2.5 0 1 0 0-5C13 2 12 7 12 7z',
    'sword'    => 'M14.5 17.5L3 6V3h3l11.5 11.5M13 19l6-6M16 16l4 4M19 21l2-2',
    'star'     => 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z',
    'key'      => 'M15 7a4 4 0 1 0-3.9 4.9L4 19v2h3v-2h2v-2h2l1.1-1.1A4 4 0 0 0 15 7zM16 6h.01',
    'calendar' => 'M4 6h16v14H4zM4 10h16M9 3v4M15 3v4M8 14h3v3H8z',
    'bot'      => 'M12 4v3M6 7h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2zM9 12h.01M15 12h.01M9 16h6',
    'twitch'   => 'M4 3h16v11l-4 4h-4l-3 3v-3H4zM10 8v4M15 8v4',
    'code'     => 'M4 7h16v10H4zM8 12h.01M12 12h.01M16 12h.01',
    'flip'     => 'M17 2l4 4-4 4M3 11V9a3 3 0 0 1 3-3h15M7 22l-4-4 4-4M21 13v2a3 3 0 0 1-3 3H3',
];
?>
<svg class="who-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($paths[$name] ?? '') ?>"/></svg>
