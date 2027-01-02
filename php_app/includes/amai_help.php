<?php
/**
 * What Uthenga AI knows besides what is on sale: how the site works, lasting facts about Malawi,
 * road distances, everyday Chichewa, spelling, what the office has taught it, and Wikipedia.
 * Anything that changes (prices, rules, opening times, who holds an office) is never kept here.
 */
require_once __DIR__ . '/financial_controls.php';
require_once __DIR__ . '/money.php';

/**
 * Road kilometres between towns. Source: UN Logistics Cluster, Malawi road network, distance matrix
 * (dlca.logcluster.org). Each row lists the distance to the towns before it, in this order. 0 is an entry
 * that contradicts the rest of the table and was left out.
 */
const AMAI_TOWNS = ['Lilongwe', 'Balaka', 'Bangula', 'Blantyre', 'Chikwawa', 'Chitipa', 'Dedza', 'Dowa', 'Karonga', 'Kasungu', 'Machinga', 'Mangochi', 'Mchinji', 'Monkey Bay', 'Mulanje', 'Mwanza', 'Mzimba', 'Mzuzu', 'Nkhata Bay', 'Nkhotakota', 'Nsanje', 'Ntcheu', 'Ntchisi', 'Rumphi', 'Salima', 'Thyolo', 'Zomba'];
const AMAI_ROADS = [[], [201], [439, 255], [311, 127, 134], [359, 175, 86, 54], [691, 889, 1127, 1000, 1047], [84, 118, 356, 229, 276, 772], [53, 254, 492, 365, 412, 669, 137], [590, 788, 1026, 899, 946, 101, 671, 568],
    [127, 328, 566, 439, 486, 564, 211, 107, 463], [250, 49, 234, 100, 154, 938, 167, 303, 837, 377], [245, 97, 325, 191, 254, 843, 159, 237, 742, 344, 91], [109, 310, 548, 421, 468, 699, 193, 158, 598, 138, 359, 408], [206, 160, 387, 253, 307, 804, 120, 198, 703, 305, 153, 63, 312],
    [378, 194, 200, 66, 120, 1066, 295, 431, 0, 505, 161, 251, 487, 314], [300, 116, 231, 104, 151, 989, 218, 354, 828, 428, 165, 214, 410, 276, 170], [278, 476, 714, 587, 634, 425, 359, 256, 324, 151, 525, 574, 286, 455, 653, 576], [367, 565, 803, 676, 723, 327, 448, 345, 226, 240, 614, 516, 375, 477, 742, 665, 117],
    [413, 465, 703, 576, 623, 374, 494, 391, 273, 286, 514, 479, 421, 440, 642, 565, 154, 47], [200, 267, 505, 378, 425, 562, 235, 142, 461, 127, 316, 281, 304, 242, 444, 367, 353, 235, 198], [488, 304, 49, 0, 135, 1176, 405, 541, 1015, 615, 282, 373, 597, 436, 249, 279, 763, 852, 752, 554],
    [158, 43, 281, 156, 201, 847, 75, 211, 746, 284, 92, 141, 267, 155, 220, 143, 434, 523, 470, 272, 330], [90, 291, 529, 402, 449, 648, 174, 53, 547, 65, 340, 290, 194, 251, 468, 391, 0, 324, 370, 89, 578, 248], [432, 630, 0, 741, 788, 276, 513, 410, 176, 305, 728, 584, 440, 545, 807, 730, 170, 68, 115, 303, 917, 588, 389],
    [103, 158, 396, 269, 316, 673, 126, 67, 572, 173, 207, 172, 207, 133, 335, 258, 464, 346, 309, 111, 445, 163, 120, 414], [358, 176, 97, 47, 101, 1046, 275, 411, 885, 485, 141, 231, 467, 294, 47, 150, 633, 722, 622, 424, 146, 200, 448, 787, 315], [286, 85, 198, 64, 118, 974, 203, 339, 815, 413, 36, 127, 395, 189, 125, 168, 561, 650, 550, 352, 247, 128, 376, 715, 243, 105]];

function amai_road(string $a, string $b): int
{
    [$i, $j] = [array_search($a, AMAI_TOWNS, true), array_search($b, AMAI_TOWNS, true)];
    if ($i === false || $j === false || $i === $j) return 0;
    $km = static fn(int $x, int $y): int => $x === $y ? 0 : AMAI_ROADS[max($x, $y)][min($x, $y)];
    $best = $km($i, $j) ?: PHP_INT_MAX;
    // Some entries in the table go the long way round. A road through another town that is shorter is the road people take.
    foreach (array_keys(AMAI_TOWNS) as $k) if ($k !== $i && $k !== $j && $km($i, $k) && $km($k, $j)) $best = min($best, $km($i, $k) + $km($k, $j));
    return $best === PHP_INT_MAX ? 0 : $best;
}

/** Everyday Chichewa and Tumbuka, turned into the words the rest understands. Longest first. */
const AMAI_CHICHEWA = [
    'ndingalipire bwanji|ndilipira bwanji|kulipira bwanji|ndimalipira bwanji|njira zolipirira' => 'how do i pay', 'ndayiwala password|ndaiwala password|password ndayiwala|password ndaiwala' => 'forgot my password', 'kumene ndingagone|malo ogona|malo wogona|nyumba ya alendo|kogona' => 'hotels',
    'ndi (?:kutali|patali|mtunda) (?:wautali )?bwanji|(?:kutali|patali) bwanji|mtunda wautali bwanji|mtunda wochuluka bwanji' => 'how far is it', 'ndingapite bwanji|ndingafike bwanji|ndipita bwanji|ndifika bwanji|njira yopita|njira yopitira' => 'how do i get', 'pafupi ndi|kufupi ndi' => 'near', 'zipatala|chipatala' => 'hospital', 'malo odyera|kokadya|kukadya|kodyera' => 'restaurants', 'polisi' => 'police', 'msika|misika' => 'market', 'tchalitchi|matchalitchi' => 'churches',
    'ndalama zingati|zingati|mtengo wake|mtengo|bei' => 'how much', 'zotchipa kwambiri|yotchipa kwambiri|zotsika mtengo|yotsika mtengo|zotchipa|yotchipa|otchipa' => 'cheapest', 'kuchokera ku|kuchoka ku|kuyambira ku' => 'from', 'kupita ku|yopita ku|opita ku|zopita ku|popita ku|kufika ku' => 'to',
    'usiku uno|usiku wa lero' => 'tonight', 'sabata ino|mulungu uno' => 'this week', 'sabata yamawa|sabata ya mawa|mulungu wamawa' => 'next week', 'mwezi uno' => 'this month', 'mwezi wamawa' => 'next month', 'lero' => 'today', 'mawa' => 'tomorrow', 'loweruka' => 'saturday', 'lamulungu' => 'sunday', 'lachisanu' => 'friday', 'lachinayi' => 'thursday', 'lachitatu' => 'wednesday', 'lachiwiri' => 'tuesday', 'lolemba' => 'monday',
    'mabasi|basi' => 'bus', 'galimoto yobwereka|kubwereka galimoto' => 'car hire', 'ndege' => 'airport', 'mowa' => 'beer', 'zakumwa' => 'drinks', 'madzi akumwa' => 'water', 'mahotelo|hotelo' => 'hotels', 'mpira wa miyendo|mpira' => 'football', 'nyimbo za uzimu|nyimbo zauzimu|za uzimu|zauzimu' => 'gospel', 'nyimbo' => 'music', 'zikondwerero|chikondwerero|phwando' => 'festival', 'matikiti|tikiti' => 'tickets',
    'nyama zakutchire|nyama za kutchire' => 'wildlife', 'njovu' => 'elephants', 'nyanja' => 'lake malawi', 'phiri|mapiri' => 'mountain', 'kuli chiyani|kuli chani|zikuchitika' => 'what is on', 'ndikufuna|nkhufuna|ndifuna' => 'i want', 'anthu awiri|awiri' => 'for two', 'ndataya|yataya|wataya' => 'lost', 'nditani|ndipange chiyani' => 'what do i do', 'masiku atatu' => '3 days', 'masiku awiri' => '2 days', 'thandizo|ndithandizeni' => 'help', 'ku|kwa' => 'in',
];

/** @return array{0:string,1:bool} the question in English words, and whether it was asked in Chichewa */
function amai_english(string $t): array
{
    // "ku" and "kwa" alone prove nothing, so another word has to be there first.
    $words = AMAI_CHICHEWA; unset($words['ku|kwa']);
    $was = $t;
    foreach ($words as $from => $to) $t = preg_replace('/\b(?:' . $from . ')\b/u', $to, $t);
    if ($t === $was && !preg_match('/\b(kodi|muli|pali|kuli|bwanji|chiyani|chani|kuti|liti|ulipo|zilipo|alipo)\b/u', $t)) return [$t, false];
    return [preg_replace(['/\b(?:ku|kwa)\b/u', '/\b(?:kodi|ndi|ya|za|wa|pali|kuli|ulipo|zilipo|alipo)\b/u', '/\s+/'], ['in', '', ' '], $t), true];
}

/** Puts right a misspelt town or a common word. @return array{0:string,1:string} the question, and the town that was guessed */
function amai_spell(string $t, array $towns): array
{
    static $common = ['hotel', 'hotels', 'lodge', 'lodges', 'hostel', 'house', 'houses', 'event', 'events', 'every', 'even', 'ticket', 'tickets', 'concert', 'festival', 'football', 'gospel', 'music', 'tomorrow', 'tonight', 'weekend', 'saturday', 'sunday', 'monday', 'friday', 'accommodation', 'transport', 'airport', 'drinks', 'whisky', 'whiskey', 'brandy', 'vodka', 'water', 'waters', 'beach', 'beaches', 'safari', 'mountain', 'elephant', 'elephants', 'payment', 'password', 'cancel', 'cheapest', 'malawi',
        'other', 'there', 'where', 'which', 'would', 'could', 'should', 'about', 'price', 'prices', 'places', 'place', 'people', 'person', 'night', 'nights', 'limbo', 'balance', 'salami', 'zombie', 'zombies', 'today', 'after', 'under', 'between', 'before', 'going', 'coming', 'doing', 'lunch', 'dinner', 'kwacha', 'money', 'mobile', 'phone', 'number', 'address', 'office', 'account', 'refund', 'delivery', 'deliver', 'party', 'plans', 'start', 'state', 'shows', 'match', 'watch', 'march', 'april', 'james', 'happy', 'honeymoon', 'children', 'family', 'swimming', 'cheap', 'table', 'visit', 'visas', 'travel', 'driver', 'drive', 'taxis', 'buses', 'coach', 'coaches', 'leave', 'leaves', 'early', 'later', 'latest', 'first', 'second', 'third', 'queen', 'queens', 'flames', 'bullets', 'dollar', 'dollars', 'pound', 'pounds', 'thanks', 'please', 'hello', 'seats', 'rooms', 'tours', 'guide', 'guides', 'island', 'forest', 'river', 'story', 'years', 'month', 'months', 'weeks', 'hours', 'times', 'lakes', 'trips', 'plane', 'flight', 'flights', 'print', 'point', 'points', 'saved', 'email', 'emails', 'wrong', 'right', 'scam', 'crown', 'green', 'black', 'white', 'sweet', 'sprite', 'fanta', 'cider', 'wines', 'beers', 'juice', 'spirit', 'spirits'];
    static $fix = ['hotel', 'hotels', 'lodge', 'lodges', 'event', 'events', 'ticket', 'tickets', 'concert', 'festival', 'football', 'tomorrow', 'weekend', 'saturday', 'accommodation', 'transport', 'airport', 'whisky', 'elephants', 'mountain', 'password', 'cheapest', 'safari'];
    $single = [];
    foreach ($towns as $name => $place) if (preg_match('/^[a-z]{5,}$/', $n = mb_strtolower((string) $name))) $single[$n] = $place;
    $guess = '';
    $t = preg_replace_callback('/\b[a-z]{5,}\b/', static function (array $m) use ($common, $fix, $single, &$guess): string {
        $w = $m[0];
        if (isset($single[$w]) || in_array($w, $common, true)) return $w;
        $most = strlen($w) >= 8 ? 2 : 1;
        $best = ''; $near = $most + 1;
        foreach ([...array_keys($single), ...$fix] as $to) {
            if ($to[0] !== $w[0] || abs(strlen($to) - strlen($w)) > $most) continue;
            // Two letters the wrong way round is one mistake, not two.
            $d = levenshtein($w, $to); if ($d === 2) for ($i = 0; $i < strlen($w) - 1; $i++) if (substr($w, 0, $i) . $w[$i + 1] . $w[$i] . substr($w, $i + 2) === $to) $d = 1;
            if ($d < $near) { $near = $d; $best = $to; }
        }
        if ($best === '') return $w;
        if (isset($single[$best])) $guess = (string) $single[$best];
        return $best;
    }, $t);
    return [$t, $guess];
}

/** How the site works, as it works today. @return array{reply:string,links:array,ask:array}|null */
function amai_help(string $t): ?array
{
    $is = static fn(string $words): bool => preg_match('/' . $words . '/', $t) === 1;
    $a = static fn(string $reply, array $links = [], array $ask = []): array => ['reply' => $reply, 'items' => [], 'links' => $links, 'ask' => $ask];
    $phone = SUPPORT_CONTACT['phone'];
    $team = ['Ask our team', 'support.php'];
    if ($is('\b(suicid\w*|kill(?:ing)? myself|end(?:ing)? my life|want to die|hurt(?:ing)? myself|self.?harm)\b')) return $a('I am sorry you are going through this. Please do not stay alone with it. Tell someone you trust right now, or go to the nearest hospital. You can also ring the police free on 997 or an ambulance on 998.');
    if ($is('\b(emergency|ambulance|accident|robbed|stolen|stole|thief|theft|attacked|police|fire brigade|hospital)\b') && !$is('\b(ticket|phone number of uthenga)\b')) return $a('In an emergency in Malawi ring the police on 997 or 990, an ambulance on 998, or the fire service on 999. These lines do not always answer, so go to the nearest hospital or police station if you can.');
    if ($is('\b(forgot\w*|reset|change|lost|wrong) (?:my |the |a )?password\b|\bpassword\b.*\b(?:forgot|reset|not work\w*|wrong)|\bcan(?:.?t|not) (?:log|sign) ?in\b')) return $a('Choose “I forgot my password” on the sign-in page, and we email you a link to make a new one. Look in your spam folder too.', [['Make a new password', 'forgot_password.php'], ['Sign in', 'login.php']]);
    if ($is('\b(otp|verification|confirm\w*) (?:code|email)\b|\b(?:no|not|never|did ?n.?t|have ?n.?t) (?:get |got |received? |receiving )?(?:my |the |a |any )?(?:code|otp)\b|\bcode\b.*\b(?:not|never|did ?n.?t)\b|\b(?:my|the) otp\b')) return $a('The code goes to your email and works for 10 minutes. Look in your spam folder, wait a minute, then choose to send it again. Check that the email address is spelt right too. Still nothing? Ring us on ' . $phone . ' and we confirm your account.', [$team]);
    if ($is('\b(sell|selling|vendor|list) (?:my |our |tickets?|rooms?|seats?|an? |here|on uthenga|events?|property|business|lodge|bus)|\b(?:become|be|register as|join as) (?:a |an )?(?:vendor|seller|partner|business|organi[sz]er)|\bregister (?:my|our|a) (?:business|company|lodge|hotel|event|bus)|\blist my\b')) {
        return $a('Register your business with your details and ID number, and confirm your account. Our team checks it before you can sell. Then you add your events, rooms, trips or tours, and see your money in your own dashboard.', [['Register a business', 'vendor/register.php'], ['Common questions', 'faq.php']], ['How much does Uthenga charge?']);
    }
    if ($is('\bticketing\b') || ($is('\b(?:sell|selling|list|put)\b') && $is('\btickets?\b') && !$is('\b(?:does|do) (?:you|uthenga) sell\b')))
        return $a('Yes, Uthenga is a ticketing system. Customers get tickets here for events, buses, taxis and tours. Each ticket has its own code, which is checked at the gate with a phone. If you run events or transport, make a business account, and once our team has checked it you can put your tickets on sale.', [['See events', 'events.php'], ['Sell your tickets', 'vendor/register.php']], ['Where is my ticket?', 'How do I pay?']);
    if ($is('\b(commission|charges?|fees?|percent\w*)\b') && $is('\b(uthenga|you|vendor|sell\w*|business\w*|take|keep)\b')) {
        return $a('Looking and booking cost you nothing extra: the price you see is the price you pay. Businesses pay Uthenga a small part of each sale, which they see before they sell.', [['For businesses', 'vendor/register.php']]);
    }
    if ($is('\b(refund\w*|money back|cancel\w*)\b')) return $a('Open the booking under My tickets and choose Cancel booking. If you have paid, that sends a refund request to our team, who check it and send the money back. For a bus seat, ask our team first, because the bus company has to release it.', [['My tickets', 'dashboard.php'], ['Ask our team', 'support.php?tab=new']]);
    if ($is('\b(paid|payment|money)\b.*\b(?:nothing|not|missing|no ticket|failed|stuck|twice|disappeared|gone)\b|\b(?:charged|paid) twice\b')) return $a('Wait a few minutes, then look under Payments in your account. If it is still not there, tell us and do not pay again. We can see every payment and will sort it out.', [['My payments', 'dashboard.php?tab=payments'], ['Tell our team', 'support.php?tab=new']]);
    if ($is('\bscan (?:to|and) pay\b')) return $a('A business shows you a code. Scan it with your phone camera, check the amount, and pay. The receipt goes to your account.', [['Common questions', 'faq.php']]);
    if ($is('\b(?:how|where|can|do|which|what)\b.*\b(?:pay|payment|paying)\b|\b(?:airtel money|mpamba|tnm|visa card|mastercard|credit card|debit card|bank transfer|paychangu|cash)\b|\bpay (?:with|by|in|using)\b')) {
        $online = uthenga_financial_callback_commit_allowed();
        $usd = $is('\b(?:dollars?|usd|\$)\b') ? (uthenga_usd_rate() > 0 ? ($online ? ' Visitors can also pay in dollars.' : ' Prices show in kwacha and in dollars.') : ' Dollar payment is not ready yet, so prices are in kwacha.') : '';
        return $a(($online ? 'You pay when you book, by Airtel Money, TNM Mpamba, card or bank, through PayChangu.' : 'Paying online is not switched on yet. It will take Airtel Money, TNM Mpamba, cards and banks. For now you can book, and drinks from our shop are paid in cash when they reach you.') . $usd . ' Never send money to a private number that says it is Uthenga.', [['Common questions', 'faq.php'], $team]);
    }
    if ($is('\b(?:where|how|get|find|see|print|show|open|download|lost)\b.*\bmy (?:e.?)?tickets?\b|\bmy tickets?\b.*\b(?:where|not|lost|show)\b|\bhow (?:do|will) i (?:get|receive) (?:the |a )?tickets?\b')) return $a('Your ticket is in your account under My tickets as soon as the booking is confirmed. Open it on your phone and show the code at the gate, or print it. Each code lets one person in, once.', [['My tickets', 'dashboard.php'], ['Sign in', 'login.php']]);
    if ($is('\blost\b.*\btickets?\b')) return $a('Nothing is lost. Your ticket stays in your account under My tickets, so open it there again or print it. Do not send the code to anyone, because it lets in the first person who shows it.', [['My tickets', 'dashboard.php']]);
    if ($is('\b(?:delete|close|remove) (?:my |the )?account\b')) return $a('Our team can close your account for you. Write from the email address of the account, so that we know it is you.', [$team, ['Privacy', 'privacy.php']]);
    if ($is('\b(?:about me|my (?:data|information|details)|remember me|privacy|are you (?:recording|listening))\b')) return $a('I only see what you type here, and I keep the last question so that you can ask “and tomorrow?”. I cannot see your bookings or payments. Please do not type passwords or card numbers.', [['Privacy', 'privacy.php']]);
    if ($is('\bhow (?:do|can|to)\b.*\b(?:book|buy|reserve)\b') && !$is('\b(?:beer|wine|drink\w*|gin)\b')) return $a('Pick what you want, choose the day and how many, and book. You need an account, which you confirm with a code we email you. You always see how many places are left and the full price first.', [['See events', 'events.php'], ['Make an account', 'register.php']], ['How do I pay?', 'Where is my ticket?']);
    if ($is('\b(?:how old|age limit|under ?age|under 18|years old|18)\b') && $is('\b(?:buy|beer|drink\w*|alcohol|shop|wine|old|age)\b')) return $a('You must be 18 or older to buy beer, wine or spirits. We may ask for your ID when we hand the order over. Water and soft drinks are for everyone.', [['Open the drinks shop', 'shop.php']]);
    if ($is('\bdeliver\w*\b')) {
        require_once __DIR__ . '/shop_helpers.php';
        $s = uthenga_shop_settings();
        return $a('Yes, the drinks shop delivers. Delivery is ' . formatMWK((float) $s['delivery_fee_mwk']) . ((float) $s['free_delivery_threshold_mwk'] > 0 ? ', and free when you spend ' . formatMWK((float) $s['free_delivery_threshold_mwk']) . ' or more' : '') . '. Put your address in when you order, and we ring you if we cannot reach it.', [['Open the drinks shop', 'shop.php'], $team]);
    }
    if ($is('\b(?:scam|legit|genuine|trust\w*|fake|real (?:company|site|website))\b')) return $a('Uthenga is run from Malawi by GiantPlus. We check every business before it can sell, the places left are counted from real bookings, and each ticket has its own code. Buy only here, and never send money to a private number that says it is us. If something looks wrong, ring ' . $phone . '.', [['About us', 'about.php'], ['Contact us', 'contact.php']]);
    if ($is('\b(?:your|uthenga(?:.?s)?|contact|office|call|ring|whatsapp|phone|email)\b.*\b(?:number|phone|email|address|office|contact|located|whatsapp)\b|\bcontact (?:you|us|uthenga)\b|\bwhere (?:is|are) (?:you|your office|uthenga)\b|\b(?:talk|speak|chat) (?:to|with) (?:a |an )?(?:real )?(?:person|human|someone|agent|staff|you)\b|\bcustomer (?:care|service)\b')) return $a('Ring or WhatsApp us on ' . $phone . ', or write to ' . SUPPORT_CONTACT['email'] . '. Questions about a booking go faster through the help centre, because we can see the booking there.', [['Help centre', 'support.php'], ['Contact us', 'contact.php']]);
    if ($is('\b(?:create|make|open|sign up|register)\b.*\b(?:account|uthenga)\b|\bsign ?up\b')) return $a('Make an account with your name, email and phone. We email you a code to confirm it, and then you can book.', [['Make an account', 'register.php'], ['For a business', 'vendor/register.php']]);
    return null;
}

/** Lasting facts. */
function amai_fact(string $t): ?array
{
    $is = static fn(string $words): bool => preg_match('/' . $words . '/', $t) === 1;
    $a = static fn(string $reply, array $links = [], array $ask = []): array => ['reply' => $reply, 'items' => [], 'links' => $links, 'ask' => $ask];
    $malawi = !preg_match('/\b(?:of|in) (?!malawi|the)[a-z]+/', $t);
    if ($is('\bcapital(?: city)?\b') && !$is('\bhotel\b') && ($malawi || $is('malawi'))) return $a('Lilongwe is the capital, since 1975. Before that it was Zomba. Blantyre is the commercial city and Mzuzu is the biggest town in the north.', [], ['Tell me about Lilongwe', 'What is on in Lilongwe?']);
    if ($is('\b(?:currency|which money|what money)\b')) return $a('Malawi uses the kwacha, written MK or MWK. Prices on Uthenga are in kwacha. The rate against the dollar changes, so check it with a bank.');
    if ($is('\b(?:do|can|could) you (?:speak|understand|know|talk)\b|\blanguages? (?:do|can) you\b')) return $a('You can ask me in English or in everyday Chichewa. I answer in English for now.', [], ['Malo ogona ku Zomba', 'Basi yopita ku Mzuzu mawa']);
    if ($is('\b(?:languages?|people speak|spoken)\b')) return $a('English is the official language and Chichewa is spoken almost everywhere. You will also hear Chitumbuka in the north, and Chiyao and Chilomwe in the south.');
    if ($is('\b(?:time zone|what time is it|local time)\b')) return $a('It is ' . uthenga_malawi('H:i') . ' in Malawi now, on ' . uthenga_malawi('l j F') . '. Malawi is two hours ahead of UTC all year.');
    if ($is('\b(?:plugs?|sockets?|adaptors?|adapters?|voltage)\b')) return $a('Malawi uses 230 volts and the three-pin British plug, type G. Bring a power bank, because the power goes off at times.');
    if ($is('\b(?:dial\w* code|country code|calling code)\b')) return $a('The country code for Malawi is +265.');
    if ($is('\bnat(?:ional)? ?geo(?:graphic\w*)?\b|\bbest of the world\b|\b(?:best.?kept|hidden) (?:secret|gem)s? (?:of|in) (?:africa|malawi)\b|\bafrica.{0,3} (?:best.?kept|hidden) (?:secret|gem)\b|\b(?:25|twenty.?five) (?:best |must.?visit )?(?:places|countries|destinations)\b|\bwhy (?:should (?:i|we|people|someone) |do people )?(?:visit|go to|come to|travel to) malawi\b')) return $a('National Geographic chose Malawi as one of the 25 places to visit in 2027, on its Best of the World list. Only two of the 25 are in Africa: Malawi, and Luxor in Egypt. It calls Malawi "Africa\'s best-kept secret" and names Liwonde, Majete, Lake Malawi and Mount Mulanje.', [['The list on National Geographic', 'https://www.nationalgeographic.com/travel/article/best-of-the-world-2027'], ['Places in Malawi', 'tourism.php']], ['Where can I see elephants?', 'Tell me about Mount Mulanje', 'Best beaches in Malawi']);
    if ($is('\b(?:nyasaland|old name|former(?:ly)? (?:name|called|known)|used to be called)\b')) return $a('Nyasaland is the old name of Malawi. It was a British protectorate called Nyasaland until independence on 6 July 1964, when it became Malawi. Nyasa was the name on old maps for the lake, now Lake Malawi.', [], ['Why should I visit Malawi?']);
    // Until somebody lists the next one.
    if ($is('\blake of stars\b') && !dbQueryOne("SELECT id FROM listings WHERE is_active = 1 AND listing_type = 'event' AND title LIKE '%Lake of Stars%' LIMIT 1") && !(uthenga_table_exists('uthenga_whats_on') && dbQueryOne("SELECT id FROM uthenga_whats_on WHERE is_active = 1 AND title LIKE '%Lake of Stars%' AND starts_on >= ? LIMIT 1", [uthenga_malawi('Y-m-d')])))
        return $a('The Lake of Stars festival did not take place in 2026. The organisers moved it to 2027 because the money was not there, and they have not given the dates yet.', [['Lake of Stars on Malawi Tourism', 'https://www.malawitourism.com/experiences/events/lake-of-stars-festival/']], ['What festivals are coming up?']);
    if ($is('\bwarm heart\b')) return $a('The Warm Heart of Africa is what people call Malawi, for how friendly people are to visitors.', [], ['Why should I visit Malawi?', 'What is on this weekend?']);
    if ($is('\bindependen\w*\b')) return $a('Malawi became independent on 6 July 1964, and 6 July is Independence Day.', [], ['What is on in July?']);
    if ($is('\b(?:best (?:time|month|season)|when (?:should|is it best|to) (?:i |to )?(?:visit|go|come)|rainy season|dry season|when does it rain)\b')) return $a('May to October is dry, and best for travelling. June and July are cool, with cold nights in the hills. September and October are hot and good for seeing animals, because they come to the water. The rains run from about November to April: green and beautiful, but some earth roads get bad.', [], ['Where can I see elephants?', 'Best beaches in Malawi']);
    if ($is('\b(?:food|eat|dish\w*|nsima|chambo|cuisine)\b') && !$is('\b(?:festival|event|restaurants?|weekend|hotel)\b')) return $a('Most meals are nsima, a thick maize porridge, with relish such as beans, greens, chicken or beef. By the lake try chambo, the best-known fish, grilled, and usipa, small dried fish. Look out for mandasi, sweet fried dough, in the morning.', [], ['Food festivals', 'Where can I stay by the lake?']);
    if ($is('\b(?:malaria|vaccin\w*|yellow fever|tap water|water safe)\b')) return $a('There is malaria all over Malawi all year, so sleep under a net and ask a clinic or pharmacist about tablets before you travel. Drink bottled or boiled water. For vaccinations, ask a travel clinic, because the advice changes.');
    if ($is('\b(?:visas?|immigration|passport)\b')) return $a('Visa rules depend on your passport and have changed more than once, so I will not guess. Check with Malawi Immigration before you travel.', [['Malawi e-visa site', 'https://www.evisa.gov.mw/']]);
    if ($is('\b(?:safe|safety|dangerous|crime)\b')) return $a('Most visits go without trouble, but take care as you would anywhere: do not walk alone after dark, keep your phone and money out of sight, and ask your lodge which places to avoid. In the lake and rivers, ask locally about crocodiles and hippos before you swim. Your own government\'s travel advice has the latest.', [], ['Best beaches in Malawi']);
    if ($is('\b(?:weather|forecast|rain(?:ing)? (?:today|tomorrow|now)|temperature|how hot|how cold)\b')) {
        $spot = uthenga_guide_place($t); $where = $spot ? ($spot['district'] !== '' && preg_match('/\b' . preg_quote(mb_strtolower($spot['district']), '/') . '\b/', $t) ? $spot['district'] : $spot['name']) : 'Lilongwe';
        return $a('I cannot see the forecast from here. Yr has a good one for ' . $where . '. As a rule it is dry from May to October, and the rains run from about November to April.', [['Forecast for ' . $where, 'https://www.yr.no/en/search?q=' . rawurlencode($where . ' Malawi')]], $spot ? ['What is on in ' . $where . '?'] : []);
    }
    return null;
}

/** What the office has taught it. @return array<int,array{ask:string,say:string,link:string}> */
function amai_taught(): array
{
    $saved = json_decode((string) getSetting('ai_answers', '[]'), true);
    return is_array($saved) ? array_values(array_filter($saved, static fn($r): bool => is_array($r) && trim((string) ($r['ask'] ?? '')) !== '' && trim((string) ($r['say'] ?? '')) !== '')) : [];
}

/** Words that carry the meaning of a question. */
function amai_words(string $t): array
{
    $dull = ['the', 'and', 'for', 'are', 'you', 'your', 'can', 'could', 'would', 'please', 'what', 'when', 'where', 'which', 'who', 'how', 'why', 'does', 'did', 'have', 'has', 'with', 'from', 'about', 'tell', 'there', 'this', 'that', 'was', 'were', 'will', 'any', 'some', 'want', 'need', 'know', 'like', 'get', 'got', 'uthenga', 'malawi', 'many', 'much', 'its', 'show', 'give', 'find'];
    return array_values(array_unique(array_map(static fn(string $w): string => strlen($w) > 4 ? preg_replace('/(?:ies|es|s|e)$/', '', $w) : $w, array_diff(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($t)), static fn(string $w): bool => mb_strlen($w) > 2), $dull))));
}

/** A taught answer fits when every word that matters in one of its questions is in this one. The closest wins. */
function amai_taught_answer(string $t): ?array
{
    $here = amai_words($t);
    if (!$here) return null;
    $best = null; $most = 0;
    foreach (amai_taught() as $r) foreach (preg_split('/[\r\n;]+/', $r['ask']) as $line) {
        $need = amai_words($line);
        if ($need && !array_diff($need, $here) && count($need) > $most) { $most = count($need); $best = $r; }
    }
    if (!$best) return null;
    $link = trim((string) ($best['link'] ?? ''));
    return ['reply' => $best['say'], 'items' => [], 'links' => $link !== '' ? [['Read more', $link]] : [], 'ask' => [], 'taught' => true];
}

/** Looks a question up in Wikipedia. It is quoted, named and linked, and only when it is about the question and about Malawi. */
function amai_wikipedia(string $question): ?array
{
    if (!function_exists('curl_init') || uthenga_env('UTHENGA_AI_WIKIPEDIA', 'on') === 'off') return null;
    $words = amai_words($question);
    if (!$words || count($words) > 8) return null;
    // The search wants whole words; the shortened ones are only for checking what comes back.
    $whole = trim(preg_replace(['/\b(?:who|what|when|where|why|how|which|tell|me|about|is|are|was|were|the|a|an|of|in|do|does|did|you|know|please|malawi)\b/i', '/[^\p{L}\p{N} ]+/u', '/\s+/'], ['', ' ', ' '], $question));
    $file = __DIR__ . '/../cache/wiki_' . hash('sha256', $whole) . '.json';
    $raw = is_file($file) && filemtime($file) > time() - 604800 ? (string) file_get_contents($file) : '';
    if ($raw === '') {
        $ask = curl_init(rtrim((string) uthenga_env('UTHENGA_AI_WIKIPEDIA_URL', 'https://en.wikipedia.org/w/api.php'), '?') . '?' . http_build_query(['action' => 'query', 'format' => 'json', 'generator' => 'search', 'gsrsearch' => $whole . ' Malawi', 'gsrlimit' => 4, 'prop' => 'extracts|info', 'exintro' => 1, 'explaintext' => 1, 'exsentences' => 3, 'exlimit' => 'max', 'inprop' => 'url']));
        curl_setopt_array($ask, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_USERAGENT => 'UthengaAI/1.0 (' . PUBLIC_BASE_URL . '; ' . SUPPORT_EMAIL . ')']);
        $raw = (string) curl_exec($ask);
        $status = curl_getinfo($ask, CURLINFO_HTTP_CODE);
        curl_close($ask);
        if ($status !== 200) { error_log('[Uthenga AI] Wikipedia answered ' . $status); return null; }
        @file_put_contents($file, $raw, LOCK_EX);
    }
    $pages = array_values(json_decode($raw, true)['query']['pages'] ?? []);
    usort($pages, static fn(array $a, array $b): int => ($a['index'] ?? 99) <=> ($b['index'] ?? 99));
    foreach ($pages as $p) {
        $text = trim(preg_replace(['/\s*\([^()]*(?:listen|pronounced|\/)[^()]*\)/u', '/\s+/'], ['', ' '], (string) ($p['extract'] ?? '')));
        if ($text === '' || stripos($p['title'] . ' ' . $text, 'malawi') === false || str_contains($text, 'may refer to')) continue;
        $in = mb_strtolower($p['title'] . ' ' . $text);
        $hit = count(array_filter($words, static fn(string $w): bool => str_contains($in, $w)));
        if ($hit < max(1, (int) ceil(count($words) * 0.7))) continue;
        // The page has to be about it, not only mention it, and a number asked about has to be there too.
        if (!array_filter($words, static fn(string $w): bool => mb_strlen($w) > 3 && !in_array($w, ['area', 'lake', 'town', 'city', 'place', 'plac', 'district', 'near', 'road'], true) && str_contains(mb_strtolower($p['title']), $w))) continue;
        if (preg_match_all('/\b\d+\b/', $question, $nums) && array_filter($nums[0], static fn(string $n): bool => !preg_match('/\b' . $n . '\b/', $in))) continue;
        while (mb_strlen($text) > 480 && preg_match('/^(.+[.!?]) [^.!?]+[.!?]?$/us', $text, $m)) $text = $m[1];
        $url = (string) ($p['fullurl'] ?? '');
        if (!preg_match('~^https://en\.wikipedia\.org/~', $url)) continue;
        return ['reply' => 'From Wikipedia: ' . mb_substr($text, 0, 600), 'items' => [], 'links' => [['Read it on Wikipedia', $url]], 'ask' => ['What is on this weekend?'], 'web' => true];
    }
    return null;
}
