<?php
/**
 * head.php — opens <html>, <head> and <body>. Include AFTER public-init.php.
 *
 * Set before including (all optional):
 *   $pageTitle  — e.g. 'About'            (becomes "About — The Saffron Thread")
 *   $pageDesc   — meta description
 *   $extraHead  — raw HTML injected at the end of <head> (extra <style>, etc.)
 *
 * IMPORTANT: this loads ONLY the Tailwind v4 browser build. It deliberately does
 * NOT load ../dist/output.css — a stale/old compiled file with an unlayered reset
 * (`*{margin:0;padding:0}`) beats Tailwind v4's layered utilities and flattens all
 * spacing. That was what made the old home page look crammed.
 */
$pageTitle = $pageTitle ?? '';
$fullTitle = $pageTitle ? $pageTitle . ' — The Saffron Thread' : 'The Saffron Thread';
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($fullTitle) ?></title>
    <?php if (!empty($pageDesc)): ?><meta name="description" content="<?= e($pageDesc) ?>"><?php endif; ?>
    <link rel="shortcut icon" href="../../Project Assets/favicon-thread.svg" type="image/x-icon">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <style>
        :root {
            --bark: #5C3D2E; --bark-dark: #3d2518; --gold: #F4C430;
            --cream: #F5EDE8; --cream-mid: #ecddd5; --muted: #7a6258; --faint: #b09a8e;
        }
        body { font-family: 'DM Sans', sans-serif; }
        h1, h2, h3, h4, .font-display { font-family: 'Playfair Display', serif; }
        /* Slideshow mechanics used by home.js (.slide / .active) */
        .slideshow { position: relative; width: 100%; overflow: hidden; }
        .slideshow .slide { position: absolute; inset: 0; opacity: 0; transition: opacity .6s ease; }
        .slideshow .slide.active { opacity: 1; }
        .slideshow .slide img { width: 100%; height: 100%; object-fit: cover; }
    </style>
    <?= $extraHead ?? '' ?>
</head>
<body class="bg-[#F5EDE8] text-[#3d2518] antialiased min-h-screen flex flex-col">