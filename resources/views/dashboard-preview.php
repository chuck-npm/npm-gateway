<?php
declare(strict_types=1);
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard Preview — NPM Gateway</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet"
          integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
    <link rel="stylesheet" href="/assets/css/dashboard-preview.css">
    <link rel="stylesheet" href="/assets/css/quick-info.css">
</head>
<body>
<a class="visually-hidden-focusable" href="#main">Skip to main content</a>
<header>
    <nav class="navbar navbar-expand-lg navbar-dark wrap" aria-label="Primary navigation">
        <a class="brand" href="/dashboard-preview">
            <svg viewBox="0 0 40 40" aria-hidden="true"><path fill="#c59a45" d="M1 33V14L19 3v30h-5V12L6 17v16zm21 0V7l16 9v17h-5V19l-6-4v18z"/></svg>
            <span>NPM <b>Gateway</b></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navigation"
                aria-controls="navigation" aria-expanded="false" aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse justify-content-end" id="navigation">
            <ul class="navbar-nav">
                <li><a class="nav-link" href="/dashboard-preview" aria-current="page">Dashboard</a></li>
                <li><button type="button" class="nav-link" data-bs-toggle="modal" data-bs-target="#quick-info">Quick Info</button></li>
                <li class="dropdown">
                    <button class="nav-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">Universal</button>
                    <div class="dropdown-menu">
                        <?php foreach ($home->universalTools as $tool): ?>
                            <?php if ($tool->enabled): ?>
                                <a class="dropdown-item" href="<?= $escape($tool->route) ?>"><?= $escape($tool->title) ?></a>
                            <?php endif; ?>
                        <?php endforeach; ?>
                        <hr class="dropdown-divider">
                        <a class="dropdown-item" href="/my/emergency-contact">Emergency Contact Information</a>
                    </div>
                </li>
                <?php if ($groups): ?>
                    <li class="dropdown">
                        <button class="nav-link dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">Corporate</button>
                        <div class="dropdown-menu">
                            <?php foreach ($groups as $label => $tools): ?>
                                <details name="corporate">
                                    <summary><?= $escape($label) ?></summary>
                                    <?php foreach ($tools as $tool): ?>
                                        <a class="dropdown-item" href="<?= $escape($tool->route) ?>"><?= $escape($tool->title) ?></a>
                                    <?php endforeach; ?>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </li>
                <?php endif; ?>
                <li>
                    <a class="nav-link" href="/notifications">Notifications
                        <?php if ($notificationCount?->outstanding > 0): ?>
                            <span class="badge text-bg-danger rounded-pill"><?= $notificationCount->outstanding ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <form method="post" action="/logout">
                        <input type="hidden" name="_token" value="<?= $escape($csrfToken) ?>">
                        <button class="nav-link signout" type="submit">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 3H4v18h7 M9 12h13l-5-5 M22 12l-5 5"/></svg>
                            Sign Out
                        </button>
                    </form>
                </li>
            </ul>
        </div>
    </nav>
</header>
<main class="wrap" id="main">
    <div class="heading">
        <div>
            <h1>Dashboard</h1>
            <p>Welcome, <?= $escape($home->welcomeName) ?>.</p>
        </div>
        <span class="demo">Demonstration data</span>
    </div>
    <section class="communities" aria-label="Community overview">
        <?php if (!$communities): ?>
            <p>No communities are available to you in this preview.</p>
        <?php endif; ?>
        <?php foreach ($communities as $card): ?>
            <article>
                <h2>
                    <a href="/community-actions/<?= rawurlencode($card['slug']) ?>">
                        <?= $escape($card['name']) ?>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 12h16l-6-6 M20 12l-6 6"/></svg>
                    </a>
                </h2>
                <dl>
                    <div><dt>Total POHs</dt><dd><?= $card['total'] ?? '—' ?></dd></div>
                    <div><dt>Vacancies</dt><dd><?= $card['vacancies'] ?? '—' ?></dd></div>
                    <div><dt>Preleased</dt><dd><?= $card['preleased'] ?? '—' ?></dd></div>
                    <div><dt>Available Vacancies</dt><dd><?= $card['available'] ?? '—' ?></dd></div>
                </dl>
                <dl class="card-summary">
                    <div class="occupancy">
                        <dt>Occupancy</dt>
                        <dd>
                            <?= $card['percentage'] === null ? '—' : number_format($card['percentage'], 1).'%' ?>
                            <?php if ($card['percentage'] !== null): ?>
                                <progress aria-label="Occupancy" max="100" value="<?= $card['percentage'] ?>"></progress>
                            <?php endif; ?>
                        </dd>
                    </div>
                    <div><dt>Current AR</dt><dd><?= $card['ar'] === null ? '—' : '$'.number_format($card['ar'], 2) ?></dd></div>
                </dl>
            </article>
        <?php endforeach; ?>
    </section>
    <footer><a href="/dashboard">Legacy Dashboard</a></footer>
</main>
<?php require __DIR__.'/components/quick-info.php'; ?>
<script defer src="/assets/js/quick-info.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-FKyoEForCGlyvwx9Hj09JcYn3nv7wiPVlz7YYwJrWVcXK/BmnVDxM+D2scQbITxI" crossorigin="anonymous"></script>
</body>
</html>
