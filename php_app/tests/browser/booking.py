"""Books an event, a tour and a room in one browser while a second browser watches the counts.
Needs a development server with tools/sample_content.php installed, and: pip install playwright
Run: python3 booking.py http://localhost/ customer@email password"""
import re, sys
from playwright.sync_api import sync_playwright
base, email, password = sys.argv[1:4]
ok = True
def check(name, good, extra=''):
    global ok; ok &= bool(good); print('PASS' if good else 'FAIL', name, extra)
number = lambda text: int(re.sub(r'\D', '', text.split(' ')[0]) or 0)
with sync_playwright() as p:
    browser = p.chromium.launch(args=['--no-sandbox'])
    buyer, watcher = (browser.new_context(service_workers='block').new_page() for _ in range(2))
    for page in (buyer, watcher): page.route(re.compile(r'^https?://(?!localhost)'), lambda r: r.abort())
    buyer.goto(base + 'login.php'); buyer.fill('input[name=email]', email); buyer.fill('input[name=password]', password)
    with buyer.expect_navigation(): buyer.evaluate("document.querySelector('input[name=password]').form.submit()")

    # Events: the count another visitor sees falls without a reload.
    watcher.goto(base + 'events.php'); spot = watcher.locator('[data-left="smp-evt-sunset:total"]').first; before = number(spot.inner_text())
    buyer.goto(base + 'event-details.php?type=event&id=smp-evt-sunset'); buyer.locator('.ld-pick', has_text='VIP').click(); buyer.fill('#ld-qty', '3')
    check('event total is price x quantity', buyer.locator('[data-total]').inner_text() == 'MK 240,000', buyer.locator('[data-total]').inner_text())
    buyer.click('button.ld-go'); buyer.wait_for_url('**/pay.php?type=event*'); check('event goes to payment', '240,000' in buyer.inner_text('body'))
    watcher.evaluate('UthengaLeft()'); watcher.wait_for_timeout(1200); check('watcher sees 3 fewer tickets', number(spot.inner_text()) == before - 3, spot.inner_text())

    # Tour
    watcher.goto(base + 'event-details.php?type=tour&id=smp-tour-island'); mark = watcher.locator('.ld-pick [data-left]').nth(1); before = number(mark.inner_text())
    buyer.goto(base + 'event-details.php?type=tour&id=smp-tour-island'); buyer.locator('.ld-pick').nth(1).click(); buyer.fill('#ld-qty', '2'); buyer.click('button.ld-go'); buyer.wait_for_url('**/pay.php?type=tour*')
    watcher.evaluate('UthengaLeft()'); watcher.wait_for_timeout(1200); check('watcher sees 2 fewer places', number(mark.inner_text()) == before - 2, mark.inner_text())

    # Room, tonight
    today = watcher.evaluate("new Date(Date.now()+72e5).toISOString().slice(0,10)"); morrow = watcher.evaluate("new Date(Date.now()+72e5+864e5).toISOString().slice(0,10)")
    watcher.goto(base + 'event-details.php?type=property&id=smp-stay-lake'); room = watcher.locator('.ld-rooms [data-left]').first; before = number(room.inner_text())
    buyer.goto(base + f'event-details.php?type=property&id=smp-stay-lake&check_in={today}&check_out={morrow}'); buyer.wait_for_selector('[data-room-list] input'); buyer.click('button.ld-go'); buyer.wait_for_url('**/pay.php?type=accommodation*')
    check('room price is one night', '140,000' in buyer.inner_text('body'))
    watcher.evaluate('UthengaLeft()'); watcher.wait_for_timeout(1200); check('watcher sees 1 fewer room', number(room.inner_text()) == before - 1, room.inner_text())
    many = buyer.evaluate("""async (id) => { const b = new FormData(); Object.entries({action:'create_booking', listing_id:id, listing_type:'event', ticket_type:'VIP', quantity:9999, csrf_token:document.querySelector('meta[name=csrf-token]').content}).forEach(([k,v])=>b.append(k,v)); return (await fetch('request_api.php',{method:'POST',body:b})).json() }""", 'smp-evt-sunset')
    check('server refuses more than are left', not many['success'], many['message'])
    browser.close()
sys.exit(0 if ok else 1)
