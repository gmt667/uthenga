<?php
require_once __DIR__ . '/includes/info_page.php';
require_once __DIR__ . '/includes/financial_controls.php';
$b = BASE_URL;
$asked = [
    'Tickets and bookings' => [
        ['Is Uthenga a ticketing system?', "Yes. Customers get tickets here for events, buses, taxis and tours, and book rooms. Each ticket has its own code, which is checked at the gate. If you run events or transport, you can <a href=\"{$b}vendor/register.php\">sell your tickets here</a>."],
        ['Where is my ticket?', "In your account, under <a href=\"{$b}dashboard.php\">My tickets</a>. Open it on your phone and show the code at the gate. You can also print it."],
        ['Can I buy tickets for friends?', 'Yes. Each ticket has its own code, so you can arrive at different times. A code lets one person in, once.'],
        ['Do I need an account?', 'You can look at everything without one. To book, you make an account and confirm it with a code we send you.'],
        ['How do I know there is really space?', 'The number of tickets, seats and rooms left on each page is counted from the bookings, and it changes while you look.'],
        ['Can I cancel?', "Open the booking in <a href=\"{$b}dashboard.php\">My tickets</a> and choose Cancel booking. If you have paid, that opens a refund request, which our team reviews. For a bus ticket, <a href=\"{$b}support.php\">ask our team</a>."],
    ],
    'Paying' => [
        ['How do I pay?', uthenga_financial_callback_commit_allowed() ? 'By Airtel Money, TNM Mpamba, card or bank, through PayChangu, our payment company. Prices are in kwacha.' : 'Paying online is not switched on yet. It will take Airtel Money, TNM Mpamba, cards and banks. Free tickets work today, and drinks from our shop are paid in cash when they reach you.'],
        ['What is scan to pay?', 'A business shows you a code. Scan it with your phone camera, check the amount, and pay. The receipt goes to your account.'],
        ['I paid but nothing happened.', "Wait a few minutes, then look under <a href=\"{$b}dashboard.php?tab=payments\">Payments</a>. If it is still not there, <a href=\"{$b}support.php\">tell us</a> and do not pay again."],
    ],
    'Drinks shop' => [['Who can buy?', 'Adults of 18 and over. We may ask for proof of age when we hand over the order.']],
    'Selling on Uthenga' => [
        ['How do I start?', "<a href=\"{$b}vendor/register.php\">Register your business</a> and confirm your account. We check your details, then you can add events, rooms, trips or tours."],
        ['How do I check tickets at the gate?', 'With any phone. Open Scan at the gate in your account and point the camera at the ticket. You can also put helpers on the gate.'],
    ],
];
uthenga_info_start('Common questions');
echo '<div class="in-ask">';
foreach ($asked as $group => $list) {
    echo '<h2>' . e($group) . '</h2>';
    foreach ($list as [$q, $a]) echo '<details><summary>' . e($q) . '</summary><p>' . $a . '</p></details>';
}
echo '<h2>Still stuck?</h2><p>Use the <a href="' . $b . 'support.php">help centre</a>, write to <a href="mailto:' . e(SUPPORT_CONTACT['email']) . '">' . e(SUPPORT_CONTACT['email']) . '</a> or call <a href="tel:' . e(preg_replace('/\(0\)|[^+\d]/', '', SUPPORT_CONTACT['phone'])) . '">' . e(SUPPORT_CONTACT['phone']) . '</a>.</p></div>';
uthenga_info_end();
