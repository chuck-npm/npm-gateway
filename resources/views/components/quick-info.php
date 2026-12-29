<?php
declare(strict_types=1);

$directory = require dirname(__DIR__, 2).'/data/quick-info.php';
$escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$phones = new \NpmGateway\Support\PhoneFormatter();
$phoneLink = static function (?string $phone) use ($phones, $escape): void {
    $number = $phones->normalize((string)$phone);
    if ($number) {
        echo '<a href="tel:'.$number.'">'.$escape($phones->format($number)).'</a>';
    }
};
$emailLink = static function (?string $email) use ($escape): void {
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo '<a href="mailto:'.$escape($email).'">'.$escape($email).'</a>';
    }
};
$copyButton = static function (string $name, string $text, string $kind = 'contact') use ($escape): void {
    $label = ['contact'=>'', 'address'=>'Copy Address', 'all'=>'Copy All'][$kind]; ?>
    <button type="button" class="qi-copy" data-kind="<?= $kind ?>" data-copy="<?= $escape($text) ?>"
            aria-label="<?= $escape(($label ?: 'Copy').' — '.$name) ?>" title="<?= $escape($label ?: 'Copy '.$name) ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <rect x="8" y="8" width="13" height="13" rx="2"/><path d="M15 5V4a1 1 0 0 0-1-1H4a1 1 0 0 0-1 1v10a1 1 0 0 0 1 1h1"/>
        </svg><?= $escape($label) ?>
    </button>
<?php }; ?>
<div class="modal fade" id="quick-info" tabindex="-1" aria-labelledby="quick-info-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="quick-info-title">Quick Info</h2>
                <span role="status" class="qi-feedback"></span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close Quick Info"></button>
            </div>
            <div class="modal-body">
                <div class="qi-tools input-group">
                    <input type="search" class="form-control" aria-label="Search Quick Info" placeholder="Search names, places, phone numbers, PropIDs…" autocomplete="off">
                    <button type="button" class="btn qi-clear" aria-label="Clear search">Clear</button>
                </div>
                <section data-group="Corporate">
                    <h3>Corporate</h3>
                    <div class="qi-staff">
                        <?php foreach ($directory['corporate'] as $person): ?>
                            <div class="qi-person" data-record>
                                <span><?= $escape($person['title']) ?></span>
                                <strong><?= $escape($person['name']) ?></strong>
                                <?php $phoneLink($person['phone']); ?>
                                <?php $emailLink($person['email']); ?>
                                <?php $copyButton($person['name'], implode("\n", $person)); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section data-group="Communities">
                    <h3>Communities</h3>
                    <div class="qi-grid">
                        <?php foreach ($directory['communities'] as $property): ?>
                            <?php
                            $address = [$property['name'], $property['street'], $property['city']];
                            $all = $address;
                            foreach ($property['contacts'] as $index => $contact) {
                                $lines = ['Contact: '.$contact['name'], 'Phone: '.$contact['phone']];
                                if ($index === 0) $address = array_merge($address, $lines);
                                $all = array_merge($all, $lines, [$contact['email']]);
                            }
                            $all[] = $property['site'];
                            $all[] = 'PropID: '.$property['propId'];
                            if (isset($property['ivr'])) $all[] = 'IVR: '.$property['ivr'];
                            $all[] = 'RenterText: '.$property['renterText'];
                            ?>
                            <div class="qi-card" data-record>
                                <h4><?= $escape($property['name']) ?></h4>
                                <div class="qi-details">
                                    <address><?= $escape($property['street']) ?><br><?= $escape($property['city']) ?></address>
                                    <?php foreach ($property['contacts'] as $contact): ?>
                                        <div class="qi-contact">
                                            <strong><?= $escape($contact['name']) ?></strong>
                                            <?php $phoneLink($contact['phone']); ?>
                                            <?php $emailLink($contact['email']); ?>
                                        </div>
                                    <?php endforeach; ?>
                                    <a href="<?= $escape($property['site']) ?>" target="_blank" rel="noopener noreferrer"><?= $escape($property['site']) ?></a>
                                </div>
                                <div class="qi-codes">
                                    <div><strong>PropID</strong> <span><?= $escape($property['propId']) ?></span></div>
                                    <?php if (isset($property['ivr'])): ?>
                                        <div><strong>IVR</strong> <?php $phoneLink($property['ivr']); ?></div>
                                    <?php endif; ?>
                                    <div><strong>RenterText</strong> <span class="qi-renter"><?= $escape($property['renterText']) ?></span></div>
                                </div>
                                <div class="qi-actions">
                                    <?php $copyButton($property['name'], implode("\n", $address), 'address'); ?>
                                    <?php $copyButton($property['name'], implode("\n", $all), 'all'); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
                <p class="qi-empty" role="status" hidden>No matching contacts or communities.</p>
            </div>
        </div>
    </div>
</div>
