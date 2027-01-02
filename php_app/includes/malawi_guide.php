<?php
/**
 * Places in Malawi: where they are, what they are known for, what people do there.
 * Only lasting facts. Prices, opening times and road conditions change, so they are never kept here.
 * name => [district, region, themes, other names, about, to do]
 */
require_once __DIR__ . '/tourism_places.php';
const UTHENGA_GUIDE = [
    'Lake Malawi' => ['', '', 'beach water', ['the lake', 'lakeshore'], 'Runs down most of the country and holds more kinds of fish than any other lake, most of them bright little cichlids. The beaches with the most places to stay are Mangochi, Cape Maclear, Salima and Nkhata Bay.', 'Swim, snorkel, dive, kayak or take a dhow.'],
    'Cape Maclear' => ['Mangochi', 'South', 'beach water romance family', ['chembe'], 'A long sandy bay beside a fishing village, inside Lake Malawi National Park, a World Heritage Site.', 'Snorkel with the fish at Otter Point and Thumbi Island, kayak, and watch the sun go down over the water.'],
    'Monkey Bay' => ['Mangochi', 'South', 'beach water', [], 'The small port where the MV Ilala is based, and the turn-off for Cape Maclear.', 'Swim at the quieter beaches nearby.'],
    'Mangochi' => ['Mangochi', 'South', 'beach town family', ['fort johnston', 'makawa'], 'The town at the foot of the lake, where the Shire River leaves it. Most of the big beach hotels are along the shore to the north.', 'Beach hotels, boat trips, and the Lake Malawi Museum in town.'],
    'Goshen City' => ['Mangochi', 'South', 'town', ['goshen', 'gosheni', 'gosheni city'], 'A new city being built on the lake shore in Mangochi district, on the road to Monkey Bay.', 'Ask what is open before you travel, because building is still going on.'],
    'Nkhata Bay' => ['Nkhata Bay', 'North', 'beach water romance', ['nkhata'], 'A steep green bay on the northern lake with small lodges stacked up the rocks and a busy ferry jetty.', 'Swim, dive, kayak or take the boat to Likoma. Chikale Beach is the easy swim.'],
    'Kande Beach' => ['Nkhata Bay', 'North', 'beach water', ['kande'], 'A wide beach south of Nkhata Bay with an island close enough to swim to.', 'Dive, ride horses along the shore, or camp.'],
    'Likoma Island' => ['Likoma', 'North', 'beach water culture romance', ['likoma', 'chizumulu'], 'An island close to the Mozambique shore, with the huge stone St Peter\'s Cathedral.', 'See the cathedral, walk or cycle the island, snorkel. You reach it by boat or small plane.'],
    'Salima' => ['Salima', 'Centre', 'beach water family', ['senga bay', 'senga'], 'The nearest lakeshore to Lilongwe. Senga Bay is the beach.', 'Swim, and take a boat to Lizard Island.'],
    'Nkhotakota' => ['Nkhotakota', 'Centre', 'wildlife culture', [], 'An old trading town on the lake where Livingstone met the slave trader Jumbe. The wildlife reserve beside it was restocked with hundreds of elephants moved from the south.', 'Walk, canoe and look for elephants in the reserve.'],
    'Liwonde National Park' => ['Machinga', 'South', 'wildlife water family', ['liwonde'], 'The Shire River park: elephants, hippos, crocodiles and a great many birds. Black rhino, cheetah and lion live here too.', 'Take a boat safari and a game drive.'],
    'Majete Wildlife Reserve' => ['Chikwawa', 'South', 'wildlife', ['majete'], 'Malawi\'s first Big Five reserve, brought back from almost nothing, in the Lower Shire south-west of Blantyre.', 'Game drives, walks, and the Kapichira Falls.'],
    'Lengwe National Park' => ['Chikwawa', 'South', 'wildlife', ['lengwe'], 'Hot, flat thicket country known for the shy nyala antelope and its buffalo.', 'Sit in a hide by a waterhole in the dry months.'],
    'Mwabvi Wildlife Reserve' => ['Nsanje', 'South', 'wildlife', ['mwabvi'], 'The smallest and least visited reserve, with sandstone gorges and odd rock shapes.', 'Go with a four-wheel drive and a guide.'],
    'Elephant Marsh' => ['Chikwawa', 'South', 'wildlife water', [], 'A great wetland on the Shire. The elephants are long gone; the birds are not.', 'Go out by canoe with a local boatman early in the morning.'],
    'Nyika National Park' => ['Rumphi', 'North', 'wildlife mountain romance', ['nyika', 'nyika plateau', 'chelinda'], 'Malawi\'s largest park: rolling high grassland with zebra, eland, roan antelope and orchids in the rains. Nights are cold all year.', 'Walk, cycle, ride and drive from Chelinda.'],
    'Vwaza Marsh' => ['Rumphi', 'North', 'wildlife', ['vwaza'], 'A small reserve below Nyika where elephants and hippos gather at Lake Kazuni.', 'Sit by the lake and wait.'],
    'Kasungu National Park' => ['Kasungu', 'Centre', 'wildlife', [], 'The second largest park, miombo woodland on the Zambian border with elephants around Lifupa.', 'Game drives and birds at Lifupa dam.'],
    'Livingstonia' => ['Rumphi', 'North', 'mountain culture', ['manchewe', 'khondowe'], 'A mission town on the escarpment high above the lake, reached by a road of hairpin bends, with a stone house museum.', 'Walk to Manchewe Falls and look down on the lake.'],
    'Mzuzu' => ['Mzimba', 'North', 'town', [], 'The Green City of the north, in Mzimba district: coffee, a big market, and buses to everywhere else up here.', 'Drink Mzuzu coffee, and visit the museum.'],
    'Viphya Plateau' => ['Mzimba', 'North', 'mountain', ['viphya', 'luwawa', 'chikangawa'], 'Pine forest and cool hills south of Mzuzu.', 'Walk, cycle and boat at Luwawa.'],
    'Karonga' => ['Karonga', 'North', 'culture beach', [], 'The far northern lake town, near the Tanzania border. A dinosaur, Malawisaurus, was found near here.', 'See the skeleton at the Cultural and Museum Centre.'],
    'Misuku Hills' => ['Chitipa', 'North', 'mountain', ['misuku'], 'Steep coffee hills and rainforest near the Tanzania border.', 'Walk through coffee farms.'],
    'Lilongwe' => ['Lilongwe', 'Centre', 'town family', [], 'The capital city, split between an Old Town with the market and a quieter City Centre. Kamuzu International Airport is about 25 kilometres north.', 'Old Town market, the Wildlife Centre, Kamuzu Mausoleum, Kumbali.'],
    'Dzalanyama Forest' => ['Lilongwe', 'Centre', 'mountain wildlife', ['dzalanyama'], 'Woodland hills south-west of Lilongwe, on the Mozambique border, loved by birders.', 'Walk and look for birds.'],
    'Dedza' => ['Dedza', 'Centre', 'mountain culture', [], 'A cool highland town between Lilongwe and Blantyre, known for its pottery.', 'Dedza Pottery, and a climb up Dedza Mountain.'],
    'Chongoni Rock Art' => ['Dedza', 'Centre', 'culture', ['chongoni', 'rock art'], 'A World Heritage Site: more than a hundred painted rock shelters in the hills near Dedza.', 'Visit with a guide.'],
    'Mua Mission' => ['Dedza', 'Centre', 'culture', ['mua', 'kungoni'], 'One of the oldest missions, with the Kungoni centre: carvers at work and the best museum of Chewa, Ngoni and Yao culture.', 'See the Chamare Museum and the masks of Gule Wamkulu.'],
    'Ntchisi Forest' => ['Ntchisi', 'Centre', 'mountain', ['ntchisi'], 'One of the last mountain rainforests in the centre, on the edge of the Rift Valley.', 'Walk under the old trees.'],
    'Kasungu' => ['Kasungu', 'Centre', 'town', [], 'A tobacco town on the M1 below a lone granite hill.', 'A stop between Lilongwe and Mzuzu.'],
    'Zomba Plateau' => ['Zomba', 'South', 'mountain romance family', ['zomba'], 'A flat-topped mountain of pine, waterfalls and cool air straight above Zomba, the old capital city until 1975.', 'Walk to Chingwe\'s Hole and Williams Falls, buy berries at the roadside.'],
    'Lake Chilwa' => ['Zomba', 'South', 'water wildlife', ['chilwa', 'chisi'], 'A shallow salty lake that dries out in bad years, full of water birds.', 'Go by canoe to Chisi Island.'],
    'Blantyre' => ['Blantyre', 'South', 'town culture', ['limbe'], 'The commercial city and the oldest town, joined to Limbe, with the most live music. Chileka is its airport.', 'Mandala House, St Michael and All Angels Church, Chichiri Museum, and Ndirande, Soche and Michiru mountains.'],
    'Mount Mulanje' => ['Mulanje', 'South', 'mountain romance', ['mulanje', 'sapitwa'], 'A granite massif rising out of the tea fields. Sapitwa, at 3,002 metres, is the highest peak in Malawi.', 'Hike from hut to hut with a guide, or swim at Dziwe la Nkhalamba and Likhubula.'],
    'Thyolo' => ['Thyolo', 'South', 'culture', ['tea estates', 'satemwa'], 'Green tea country between Blantyre and Mulanje.', 'Walk a tea estate and taste what it makes.'],
    'Chiradzulu Mountain' => ['Chiradzulu', 'South', 'mountain culture', ['chiradzulu'], 'The hills where John Chilembwe had his mission before the 1915 uprising.', 'Walk the forest reserve.'],
    'Ntcheu' => ['Ntcheu', 'Centre', 'town', [], 'A highland district on the M1 along the Mozambique border, home of the Maseko Ngoni.', 'A stop for potatoes and vegetables on the road between Lilongwe and Blantyre.'],
    'Balaka' => ['Balaka', 'South', 'town', [], 'A trading town where the roads to the lake and the south part.', 'Change buses here for Mangochi.'],
    'Mchinji' => ['Mchinji', 'Centre', 'town', [], 'The border town on the road from Lilongwe to Chipata in Zambia.', 'Cross for South Luangwa.'],
    'Mwanza' => ['Mwanza', 'South', 'town', [], 'The border on the road from Blantyre to Tete in Mozambique, known for its tangerines.', 'Buy fruit in season.'],
    'Nsanje' => ['Nsanje', 'South', 'culture', ['khulubvi'], 'The southern tip and one of the hottest places in the country. The Khulubvi shrine is here.', 'Come for the Khulubvi festival.'],
    'Ekwendeni' => ['Mzimba', 'North', 'culture', ['mzimba'], 'Ngoni country in the north.', 'The Umthetho festival is held at Hora Mountain in Mzimba.'],
];
const UTHENGA_GUIDE_THEMES = ['beach' => ['/\b(beach(?:es)?|swim\w*|lake ?shore|by the lake|snorkel\w*|div(?:e|ing)|kayak\w*)\b/', 'For the lake'], 'wildlife' => ['/\b(wildlife|safari|animals?|elephants?|hippos?|lions?|rhinos?|birds?|national parks?|game drives?|big five)\b/', 'For wildlife'], 'mountain' => ['/\b(mountains?|hik\w*|climb\w*|trek\w*|waterfalls?|cool(?:er)? weather|plateaus?|highlands?)\b/', 'For mountains and walking'], 'culture' => ['/\b(culture|cultural|history|historic\w*|museums?|rock art|mission|traditions?)\b/', 'For history and culture'], 'romance' => ['/\b(honeymoon\w*|romantic|romance|anniversary|couples?|just the two of us)\b/', 'For two people who want somewhere special'], 'family' => ['/\b(kids?|child(?:ren)?|famil(?:y|ies)|toddlers?)\b/', 'With children']];

/** name => row, or null. The longest name wins, so "Liwonde National Park" beats "Liwonde". */
function uthenga_guide_place(string $text): ?array
{
    static $names = null;
    if ($names === null) {
        $names = [];
        foreach (UTHENGA_GUIDE as $name => $row) foreach ([$name, ...$row[3]] as $n) $names[mb_strtolower($n)] = $name;
        uksort($names, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
    }
    $text = mb_strtolower($text);
    $in = static fn(string $n): bool => preg_match('/\b' . preg_quote(mb_strtolower($n), '/') . '\b/u', $text) === 1;
    $found = '';
    foreach ($names as $n => $name) if ($in((string) $n)) { $found = (string) $n; break; }
    // Smaller places have a page of their own. The longer name wins: Fort Mangochi is not Mangochi.
    foreach (UTHENGA_PLACES as $p) if (strlen($p['n']) > strlen($found) && $in($p['n'])) return ['name' => $p['n'], 'district' => $p['d'], 'region' => $p['r'], 'about' => $p['about'][0], 'do' => implode('. ', array_slice($p['do'], 0, 2)) . '.'];
    if ($found === '') return null;
    $name = $names[$found];
    return ['name' => $name, 'district' => UTHENGA_GUIDE[$name][0], 'region' => UTHENGA_GUIDE[$name][1], 'about' => UTHENGA_GUIDE[$name][4], 'do' => UTHENGA_GUIDE[$name][5]];
}
