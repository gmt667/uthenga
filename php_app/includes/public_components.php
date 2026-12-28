<?php
/** Shared building blocks for the public website. */

/** The marketplace finder: one ticket, five ways to start. */
function ut_finder(string $active = 'bus', array $places = [], array $values = []): void
{
    $modes = ['bus' => 'Bus', 'taxi' => 'Taxi', 'events' => 'Events', 'stay' => 'Stay', 'ask' => 'Ask Amai'];
    $value = static fn(string $key): string => e((string) ($values[$key] ?? ''));
    ?>
    <div class="ut-finder" data-finder>
      <div class="ut-finder__tabs" role="tablist" aria-label="What are you looking for?">
        <?php foreach ($modes as $key => $label): ?>
          <button type="button" role="tab" id="finder-tab-<?= $key ?>" aria-controls="finder-<?= $key ?>" aria-selected="<?= $key === $active ? 'true' : 'false' ?>" tabindex="<?= $key === $active ? '0' : '-1' ?>"><?= e($label) ?></button>
        <?php endforeach; ?>
      </div>

      <form class="ut-ticket" role="tabpanel" id="finder-bus" aria-labelledby="finder-tab-bus" action="<?= BASE_URL ?>bus-tickets.php" <?= $active === 'bus' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>From</span><input name="from" list="ut-places" autocomplete="off" placeholder="Lilongwe" value="<?= $value('from') ?>"></label>
          <label class="ut-field"><span>To</span><input name="to" list="ut-places" autocomplete="off" placeholder="Blantyre" value="<?= $value('to') ?>"></label>
          <label class="ut-field"><span>Date</span><input name="date" type="date" min="<?= date('Y-m-d') ?>" value="<?= $value('date') ?>"></label>
          <label class="ut-field ut-field--small"><span>Seats</span><select name="passengers"><?php for ($n = 1; $n <= 6; $n++): ?><option><?= $n ?></option><?php endfor; ?></select></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Find a bus</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-taxi" aria-labelledby="finder-tab-taxi" action="<?= BASE_URL ?>mbanda/index.php" <?= $active === 'taxi' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Pick me up in</span><input name="pickup" list="ut-places" autocomplete="off" placeholder="Area 25, Lilongwe"></label>
          <label class="ut-field"><span>Take me to</span><input name="destination" list="ut-places" autocomplete="off" placeholder="City Centre"></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Find a ride</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-events" aria-labelledby="finder-tab-events" action="<?= BASE_URL ?>events.php" <?= $active === 'events' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>What do you feel like?</span><select name="group"><option value="">Anything</option><?php foreach (uthenga_event_groups() as $key => $group): ?><option value="<?= e($key) ?>"><?= e($group['label']) ?></option><?php endforeach; ?></select></label>
          <label class="ut-field"><span>When?</span><select name="date_preset"><option value="">Any date</option><option value="today">Today</option><option value="this_week">This week</option><option value="this_month">This month</option></select></label>
          <label class="ut-field"><span>Artist, team or venue</span><input name="q" type="search" placeholder="Optional"></label>
        </div>
        <button class="ut-ticket__stub" type="submit">See events</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-stay" aria-labelledby="finder-tab-stay" action="<?= BASE_URL ?>hotels.php" <?= $active === 'stay' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Where?</span><input name="q" list="ut-places" autocomplete="off" placeholder="Mangochi, Zomba, a lodge name"></label>
          <label class="ut-field"><span>Rated at least</span><select name="rating"><option value="">Any rating</option><option value="3">3 stars</option><option value="4">4 stars</option><option value="4.5">4.5 stars</option></select></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Find a room</button>
      </form>

      <form class="ut-ticket" role="tabpanel" id="finder-ask" aria-labelledby="finder-tab-ask" action="<?= BASE_URL ?>ai/chat.php" <?= $active === 'ask' ? '' : 'hidden' ?>>
        <div class="ut-ticket__fields">
          <label class="ut-field"><span>Tell Amai, our travel assistant, what you need</span><input name="q" required placeholder="Three days in Mangochi for two people, under MK 300,000"></label>
        </div>
        <button class="ut-ticket__stub" type="submit">Ask Amai</button>
      </form>

      <datalist id="ut-places"><?php foreach ($places as $place): ?><option value="<?= e($place) ?>"></option><?php endforeach; ?></datalist>
    </div>
    <?php
}

/** One line of the gig guide. */
function ut_event_row(array $event): void
{
    $time = strtotime((string) $event['date']);
    ?>
    <li class="ut-gig" data-groups="<?= e(implode(' ', $event['groups'])) ?>">
      <a href="<?= e($event['detail_url']) ?>">
        <time datetime="<?= e($event['date']) ?>"><b><?= date('j', $time) ?></b><span><?= date('D, M', $time) ?></span></time>
        <img src="<?= e($event['image']) ?>" alt="" loading="lazy" width="84" height="84">
        <span class="ut-gig__what"><strong><?= e($event['title']) ?></strong><span><?= e($event['location']) ?></span></span>
        <span class="ut-gig__kind"><?= e($event['category']) ?></span>
        <span class="ut-gig__price"><?= e($event['price_label']) ?></span>
      </a>
    </li>
    <?php
}
