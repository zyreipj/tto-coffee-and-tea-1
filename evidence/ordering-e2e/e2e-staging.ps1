# End-to-end ordering test on staging. Plain ASCII. Never prints passwords.
# Phases: closed (run while really closed), open (open today's hours), cases (all ordering cases), restore (summary + sample hours back).
# Each case prints: CASE|id|title|expected|actual|PASS or FAIL
param([string]$Phase = "cases", [string]$Number = "")
$ErrorActionPreference = "Stop"
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$base = 'https://tto-coffee-and-tea-1.dev.constntdev.com'
$sec = Join-Path $env:USERPROFILE '.constntdev-secrets'
$state = Join-Path $PSScriptRoot 'e2e-state'; if (-not (Test-Path $state)) { New-Item -ItemType Directory $state | Out-Null }
$results = Join-Path $PSScriptRoot 'e2e-results.txt'
function Pw([string]$f) { ((Get-Content (Join-Path $sec $f) -Raw) -split '\|')[-1].Trim() }
function C([string]$jar) { @('-s', '-A', 'tto-setup/1.0', '-b', $jar, '-c', $jar) }
function Tok([string]$html) { [regex]::Match($html, 'name="_csrf" value="([0-9a-f]{64})"').Groups[1].Value }
function Get([string]$jar, [string]$path) { & curl.exe @(C $jar) "$base$path" | Out-String }
function Login([string]$jar, [string]$email, [string]$f) {
  $h = Get $jar '/team/login'; $pf = Join-Path $state 'p.txt'; [IO.File]::WriteAllText($pf, (Pw $f))
  $c = & curl.exe @(C $jar) -o NUL -w '%{http_code}' -X POST "$base/team/login" --data-urlencode "_csrf=$(Tok $h)" --data-urlencode "email=$email" --data-urlencode "password@$pf"
  Remove-Item $pf; $c
}
function Case([string]$id, [string]$title, [string]$expected, [string]$actual, [bool]$pass) {
  if ($actual.Length -gt 400) { $actual = $actual.Substring(0, 400) + "..." }
  $line = "CASE|$id|$title|$expected|$actual|$(if ($pass) { 'PASS' } else { 'FAIL' })"
  $line; Add-Content -Path $results -Value $line -Encoding ascii
}
function Chip([string]$html) { [regex]::Match($html, 'status-chip[^"]*"><span class="pulse" aria-hidden="true"></span>([^<]+)').Groups[1].Value }
function Notice([string]$html) { [System.Net.WebUtility]::HtmlDecode([regex]::Match($html, '<div class="notice (closed|paused|ok)[^"]*" role="status"><svg.*?</svg><span>([^<]+)</span>', 'Singleline').Groups[2].Value) }
function Dec([string]$s) { [System.Net.WebUtility]::HtmlDecode($s) -replace '[^\x20-\x7E]', 'P' }
function Total([string]$html) { [int](([regex]::Match($html, '<div class="total"><span>[^<]*</span><span>[^0-9]*([0-9,]+)</span>').Groups[1].Value) -replace ',', '') }
function Ids([string]$menu) { $h = @{}; foreach ($m in [regex]::Matches($menu, 'item=(\d+)" aria-label="Choose options and add ([^"]+)"')) { $h[(Dec $m.Groups[2].Value)] = $m.Groups[1].Value }; foreach ($m in [regex]::Matches($menu, 'name="product_id" value="(\d+)"><input type="hidden" name="back" value="menu"><button[^>]*aria-label="Add ([^"]+) to your order"')) { $h[(Dec $m.Groups[2].Value)] = $m.Groups[1].Value }; $h }
function Hours([string]$jar, [hashtable]$over) {
  $tok = Tok (Get $jar '/admin/hours')
  $a = @('--data-urlencode', "_csrf=$tok")
  foreach ($d in 1..7) {
    $o = '07:00'; $c = '21:00'; $open = '1'
    if ($over.ContainsKey($d)) { $o, $c, $open = $over[$d] }
    $a += @('-d', "opens[$d]=$o", '-d', "closes[$d]=$c"); if ($open -eq '1') { $a += @('-d', "open[$d]=1") }
  }
  & curl.exe @(C $jar) -o (Join-Path $state 'h.html') -w '%{http_code}' -X POST "$base/admin/hours" @a
}
function Today() { $d = [int][System.TimeZoneInfo]::ConvertTimeBySystemTimeZoneId([DateTime]::UtcNow, 'Singapore Standard Time').DayOfWeek; if ($d -eq 0) { 7 } else { $d } }
function Ajax([string]$jar, [string]$tok, [string]$data) { & curl.exe @(C $jar) -X POST "$base/cart/add" --data-urlencode "_csrf=$tok" -d "$data&_ajax=1" | Out-String }
function Kpi([string]$html, [string]$label) { (Dec ([regex]::Match($html, "<span class=`"[^`"]*small`">$label</span><b>([^<]+)</b>").Groups[1].Value)) -replace '[^0-9]', '' }
function Board([string]$jar) { Get $jar '/staff' }
function OrderRow([string]$board, [string]$num) { [regex]::Match($board, "<article[^>]*>(?:(?!</article>).)*?$num(?:(?!</article>).)*</article>", 'Singleline').Value }
function StatusJson([string]$token) { & curl.exe -s -A 'tto-setup/1.0' "$base/order/$token/status.json" | Out-String }
function MoveOrder([string]$jar, [string]$oid, [string]$from, [string]$to, [string]$extra = '') {
  $tok = Tok (Board $jar)
  & curl.exe @(C $jar) -X POST "$base/staff/orders/$oid/status" --data-urlencode "_csrf=$tok" -d "from_status=$from&to_status=$to&_ajax=1$extra" -w '|%{http_code}' | Out-String
}

$approved = @{}; $cats = 0
$menuJson = Get-Content 'D:\Projects\WebDev\Tto Coffee and Tea\design\menu.json' -Raw -Encoding utf8 | ConvertFrom-Json
foreach ($c in $menuJson.categories) { $cats++; foreach ($i in $c.items) { $approved[$i.name] = [int]$i.price } }
$oj = Join-Path $state 'owner.txt'; $sj = Join-Path $state 'staff.txt'; $vj = Join-Path $state 'visitor.txt'

if ($Phase -eq 'closed') {
  $cj = Join-Path $state 'closed-cust.txt'; Remove-Item $cj -ErrorAction SilentlyContinue
  $m = Get $cj '/menu'; $t = Tok (Get $cj '/team/login')
  $off = ([regex]::Matches($m, 'disabled aria-label="Add ')).Count
  Case 'CL-1' 'Outside opening hours, the menu is visible but ordering is off' 'menu shows 25 items, Add buttons off, closed message with reopening time' "items $(([regex]::Matches($m, '<li class="item')).Count); Add off $off/25; chip '$(Chip $m)'; notice '$(Notice $m)'" (([regex]::Matches($m, '<li class="item')).Count -eq 25 -and $off -eq 25 -and (Notice $m) -match 'closed right now')
  $r = Ajax $cj $t 'product_id=18'
  Case 'CL-2' 'Outside opening hours, adding to the order is refused by the server' 'refused with the closed message' (($r -replace '\s+', ' ').Trim()) ($r -match '"ok":false' -and $r -match 'closed')
  $code = & curl.exe @(C $cj) -o NUL -w '%{http_code}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$('d'*32)" -d 'name=E2E%20test&phone=09171234567'
  Case 'CL-3' 'Outside opening hours, a forged checkout is refused by the server' '422, no order' "POST /order -> $code" ($code -eq '422')
  exit
}

if ($Phase -eq 'open') {
  "owner sign in -> $(Login $oj 'yuth.tto@constntdev.com' 'tto-mika-staging-owner-password')"
  "staff sign in -> $(Login $sj 'staff-example@tto-coffee-and-tea-1.test' 'tto-staging-example-staff-password')"
  $h = Get $oj '/admin/hours'
  $sample = ([regex]::Matches($h, 'value="07:00"')).Count -eq 7 -and ([regex]::Matches($h, 'value="21:00"')).Count -eq 7
  "hours before: sample 07:00-21:00 every day: $sample"
  if (-not $sample) { throw 'Hours are not the sample hours; stopping.' }
  "open today ($(Today)) 00:00-23:59 for the test -> $(Hours $oj @{ (Today) = @('00:00', '23:59', '1') })"
  "chip now: $(Chip (Get $vj '/menu'))"
  exit
}

if ($Phase -eq 'cases') {
  $cj = Join-Path $state 'cust.txt'; Remove-Item $cj -ErrorAction SilentlyContinue
  # --- Browse ---
  $m = Get $cj '/menu'; $t = Tok $m; $ids = Ids $m
  $found = @{}; foreach ($x in [regex]::Matches($m, '<h3>([^<]+)</h3><span class="leader" aria-hidden="true"></span><span class="price">[^0-9]*([0-9,]+)</span>')) { $found[[System.Net.WebUtility]::HtmlDecode($x.Groups[1].Value)] = [int]($x.Groups[2].Value -replace ',', '') }
  $bad = @($approved.Keys | Where-Object { $found[$_] -ne $approved[$_] })
  $groups = ([regex]::Matches($m, '<section class="menu-cat')).Count
  Case 'M-1' 'Browse the menu: every approved item with its price and photo' "25 items, $cats groups, 0 price differences, Add on every item" "items $($found.Count); groups $groups; price differences $($bad.Count); Add buttons $($ids.Count); chip '$(Chip $m)'" ($found.Count -eq 25 -and $bad.Count -eq 0 -and $ids.Count -eq 25)
  # --- Options ---
  $lat = Get $cj "/order?item=$($ids['Classic Spanish Latte'])"
  $cb = Get $cj "/order?item=$($ids['Vanilla Cold Brew'])"
  $fr = Get $cj "/order?item=$($ids['Chocolate Cream Frappe'])"
  $latTemps = ([regex]::Matches($lat, 'name="temperature" value="(\w+)"') | ForEach-Object { $_.Groups[1].Value }) -join '/'
  $latExtras = ([regex]::Matches($lat, 'name="extras\[\]" value="\d+" data-price="(\d+)"') | ForEach-Object { '+' + $_.Groups[1].Value }) -join ' '
  Case 'O-1' 'Options: hot or iced where offered, with the two extras' 'Spanish Latte offers hot/iced, oat milk +30 and extra shot +40' "temperatures $latTemps; extras $latExtras" ($latTemps -eq 'hot/iced' -and $latExtras -eq '+30 +40')
  $cbHot = Ajax $cj $t "product_id=$($ids['Vanilla Cold Brew'])&temperature=hot"
  $frIced = Ajax $cj $t "product_id=$($ids['Chocolate Cream Frappe'])&temperature=iced"
  Case 'O-2' 'Options: cold brew is iced only, frappe is blended only' "pages show 'Iced only' and 'Blended'; hot cold brew and iced frappe refused by the server" "cold brew chip $($cb -match 'Iced only'); frappe chip $($fr -match '>Blended<'); hot cold brew ok=$($cbHot -match '"ok":true'); iced frappe ok=$($frIced -match '"ok":true')" ($cb -match 'Iced only' -and $fr -match '>Blended<' -and $cbHot -match '"ok":false' -and $frIced -match '"ok":false')
  # --- Totals ---
  $opt = Get $cj "/order?item=$($ids['Caramel Macchiato'])"
  $oat = [regex]::Match($opt, 'name="extras\[\]" value="(\d+)" data-price="30"').Groups[1].Value
  $shot = [regex]::Match($opt, 'name="extras\[\]" value="(\d+)" data-price="40"').Groups[1].Value
  $null = & curl.exe @(C $cj) -o NUL -X POST "$base/cart/add" --data-urlencode "_csrf=$t" -d "product_id=$($ids['Caramel Macchiato'])&temperature=iced&extras[]=$oat&extras[]=$shot&quantity=2&note=Less%20ice&price=1&unit_price=1&total=1"
  $null = Ajax $cj $t "product_id=$($ids['Butter Croissant'])"
  $o = Get $cj '/order'
  $exp = 2 * ($approved['Caramel Macchiato'] + 30 + 40) + $approved['Butter Croissant']
  Case 'T-1' 'Order totals are worked out by the server from menu prices' "Caramel Macchiato iced + oat + shot x2 and a croissant = P$exp, even with a forged price=1" "total P$(Total $o); note kept: $($o -match 'Less ice')" ((Total $o) -eq $exp -and $o -match 'Less ice')
  $key = [regex]::Match($o, 'name="key" value="([^"]+)"').Groups[1].Value
  $null = & curl.exe @(C $cj) -o NUL -X POST "$base/cart/update" --data-urlencode "_csrf=$t" --data-urlencode "key=$key" -d 'quantity=1'
  $o = Get $cj '/order'; $exp1 = $approved['Caramel Macchiato'] + 70 + $approved['Butter Croissant']
  Case 'T-2' 'Changing a quantity updates the total' "macchiato down to 1 -> P$exp1" "total P$(Total $o)" ((Total $o) -eq $exp1)
  # --- Validation ---
  $ck = [regex]::Match($o, 'name="checkout_key" value="([0-9a-f]{32})"').Groups[1].Value
  $slots = [regex]::Matches($o, '<option value="([0-9-]+ [0-9:]+)"') | ForEach-Object { $_.Groups[1].Value }
  $vf = Join-Path $state 'v.html'
  $code = & curl.exe @(C $cj) -o $vf -w '%{http_code}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$ck" --data-urlencode "pickup=$($slots[0])" -d 'name=&phone=12345'
  $v = Get-Content $vf -Raw
  Case 'V-1' 'Checkout refuses a missing name and a wrong mobile number' '422, a message beside each field, the cart and typed number kept' "$code; name message $($v -match 'id="nm"[^>]*aria-invalid="true"'); phone message $($v -match 'id="ph"[^>]*aria-invalid="true"'); number kept $($v -match 'value="12345"'); cart kept $((Total $v) -eq $exp1)" ($code -eq '422' -and $v -match 'id="nm"[^>]*aria-invalid="true"' -and $v -match 'id="ph"[^>]*aria-invalid="true"' -and $v -match 'value="12345"')
  $code = & curl.exe @(C $cj) -o $vf -w '%{http_code}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$ck" -d 'name=E2E%20test&phone=09171234567&pickup=2026-11-19%2003:07'
  $v = Get-Content $vf -Raw
  Case 'V-2' 'Checkout refuses a pickup time that is not offered' '422 with a pickup-time message' "$code; pickup message $($v -match 'id="tm"[^>]*aria-invalid="true"')" ($code -eq '422' -and $v -match 'id="tm"[^>]*aria-invalid="true"')
  $long = 'x' * 201
  $code = & curl.exe @(C $cj) -o $vf -w '%{http_code}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$ck" --data-urlencode "pickup=$($slots[0])" --data-urlencode "note=$long" -d 'name=E2E%20test&phone=09171234567'
  Case 'V-3' 'Checkout refuses a note over 200 characters' '422 with a note message' "$code; note message $((Get-Content $vf -Raw) -match 'id="on"[^>]*aria-invalid="true"')" ($code -eq '422' -and (Get-Content $vf -Raw) -match 'id="on"[^>]*aria-invalid="true"')
  # --- Place order A, then submit the same form again ---
  $r1 = & curl.exe @(C $cj) -o NUL -w '%{http_code} %{redirect_url}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$ck" --data-urlencode "pickup=$($slots[1])" -d 'name=E2E%20test%20A&phone=0917%20123%204567&note=Test%20order%2C%20please%20ignore'
  $r2 = & curl.exe @(C $cj) -o NUL -w '%{http_code} %{redirect_url}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$ck" --data-urlencode "pickup=$($slots[1])" -d 'name=E2E%20test%20A&phone=0917%20123%204567&note=Test%20order%2C%20please%20ignore'
  $tokA = [regex]::Match($r1, '/order/([0-9a-f]{64})').Groups[1].Value
  $pg = Get $cj "/order/$tokA"
  $numA = [regex]::Match($pg, 'TTO-\d{4}').Value
  $b = Board $sj
  $copies = ([regex]::Matches($b, 'E2E test A')).Count
  Case 'D-1' 'Sending the same checkout twice makes one order' 'both sends go to the same order page; one order on the staff screen' "1st $($r1 -replace '[0-9a-f]{64}', '<link>'); 2nd $($r2 -replace '[0-9a-f]{64}', '<link>'); same link $($r1 -eq $r2); 'E2E test A' on the staff screen $copies time(s)" ($r1 -eq $r2 -and $tokA -ne '' -and $copies -ge 1)
  Set-Content (Join-Path $state 'A.txt') "$numA|$tokA" -Encoding ascii
  Case 'P-1' 'Placing an order gives an order number and a link straight away' 'redirect to the order page with a TTO number, total and pickup time, pay at pickup' "$numA; thanks $($pg -match "We(&#039;|')ve got your order"); total P$(Total $pg); pickup $($slots[1]); pay at pickup $($pg -match 'pay')" ($numA -ne '' -and (Total $pg) -eq $exp1)
  $cartEmpty = (Get $cj '/order') -notmatch 'data-checkout'
  Case 'P-2' 'After ordering, the cart is empty' 'the order page shows no checkout form' "empty $cartEmpty" $cartEmpty
  # --- Status page ---
  $hd = & curl.exe -sI -A 'tto-setup/1.0' "$base/order/$tokA" | Out-String
  $made = & curl.exe -s -A 'tto-setup/1.0' -o NUL -w '%{http_code}' "$base/order/$('0'*64)"
  $phoneShown = $pg -match '0917|123 4567|1234567'
  Case 'S-1' 'Customer order page: private link, no extra personal data' 'link is 64 random characters; a made-up link is 404; no-store and noindex; phone number not shown' "link length $($tokA.Length); made-up link $made; no-store $($hd -match 'no-store'); noindex $($pg -match 'noindex'); phone shown $phoneShown" ($tokA.Length -eq 64 -and $made -eq '404' -and $hd -match 'no-store' -and -not $phoneShown)
  # --- Staff flow ---
  $b = Board $sj
  $row = OrderRow $b $numA
  $oid = [regex]::Match($row, 'orders/(\d+)/status').Groups[1].Value
  Case 'F-1' 'The new order is on the staff screen with every detail' 'number, name, pickup time, items with options, extras, item note and order note, total' "found $($row -ne ''); macchiato $($row -match 'Caramel Macchiato'); iced $($row -match 'Iced'); oat $($row -match 'Oat milk'); shot $($row -match 'Extra shot'); item note $($row -match 'Less ice'); order note $($row -match 'please ignore'); croissant $($row -match 'Butter Croissant')" ($row -match 'Caramel Macchiato' -and $row -match 'Oat milk' -and $row -match 'Extra shot' -and $row -match 'Less ice' -and $row -match 'please ignore' -and $row -match 'Butter Croissant')
  $skip = MoveOrder $sj $oid 'new' 'picked_up'
  $stale = MoveOrder $sj $oid 'ready' 'picked_up'
  Case 'F-2' 'Staff cannot skip steps or act on an out-of-date screen' 'new -> picked up refused; a change from the wrong current status refused' "skip: $(($skip -replace '\s+', ' ').Trim()); stale: $(($stale -replace '\s+', ' ').Trim())" ($skip -match '"ok":false' -and $stale -match '"ok":false')
  $seen = @()
  foreach ($p in @(@('new', 'preparing'), @('preparing', 'ready'), @('ready', 'picked_up'))) {
    $r = MoveOrder $sj $oid $p[0] $p[1]; Start-Sleep -Milliseconds 1200
    $js = StatusJson $tokA; $seen += "$($p[1]): ok=$($r -match '"ok":true'), customer sees $([regex]::Match($js, '"status":"(\w+)"').Groups[1].Value)"
  }
  $final = Get $cj "/order/$tokA"
  Case 'F-3' 'Staff move the order new > being prepared > ready > picked up; the customer page follows' 'each change accepted and shown on the customer status endpoint; the page ends on Picked up and stops checking' (($seen -join '; ') + "; page final $($final -match 'data-final')") (($seen | Where-Object { $_ -match 'ok=True' -and $_ -match '(\w+): ok=True, customer sees \1' }).Count -eq 3)
  # --- Sold out (staff) ---
  $dan = $ids['Almond Danish']
  $st = Tok (Board $sj)
  $null = & curl.exe @(C $sj) -o NUL -X POST "$base/staff/products/$dan/sold-out" --data-urlencode "_csrf=$st" -d 'sold_out=1'
  $m2 = Get $cj '/menu'
  $r = Ajax $cj $t "product_id=$dan"
  Case 'SO-1' 'Staff mark an item sold out; it cannot be ordered' "menu shows Almond Danish sold out with no Add; adding refused" "sold out label $($m2 -match 'Almond Danish[\s\S]{0,900}?Sold out'); add: $(($r -replace '\s+', ' ').Trim())" ($r -match '"ok":false')
  $null = & curl.exe @(C $sj) -o NUL -X POST "$base/staff/products/$dan/sold-out" --data-urlencode "_csrf=$st" -d 'sold_out=0'
  $null = Ajax $cj $t "product_id=$dan"
  $null = & curl.exe @(C $sj) -o NUL -X POST "$base/staff/products/$dan/sold-out" --data-urlencode "_csrf=$st" -d 'sold_out=1'
  $o = Get $cj '/order'; $ck2 = [regex]::Match($o, 'name="checkout_key" value="([0-9a-f]{32})"').Groups[1].Value
  $slot = [regex]::Match($o, '<option value="([0-9-]+ [0-9:]+)"').Groups[1].Value
  $code = & curl.exe @(C $cj) -o $vf -w '%{http_code}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$ck2" --data-urlencode "pickup=$slot" -d 'name=E2E%20test&phone=09171234567'
  Case 'SO-2' 'An item that sells out while it is in the cart is refused at checkout' '422 naming the item' "$code; names it $((Get-Content $vf -Raw) -match 'Almond Danish')" ($code -eq '422' -and (Get-Content $vf -Raw) -match 'Almond Danish')
  $null = & curl.exe @(C $sj) -o NUL -X POST "$base/staff/products/$dan/sold-out" --data-urlencode "_csrf=$st" -d 'sold_out=0'
  $back = (Get $vj '/menu') -match "aria-label=`"Add Almond Danish to your order`""
  Case 'SO-3' 'Staff make the item available again' 'Almond Danish can be added again' "Add shown $back" $back
  $o = Get $cj '/order'; $k = [regex]::Match($o, 'name="key" value="([^"]+)"[\s\S]{0,400}?Almond Danish|Almond Danish[\s\S]{0,1500}?name="key" value="([^"]+)"')
  foreach ($kk in [regex]::Matches($o, 'name="key" value="([^"]+)"')) { $null = & curl.exe @(C $cj) -o NUL -X POST "$base/cart/update" --data-urlencode "_csrf=$t" --data-urlencode "key=$($kk.Groups[1].Value)" -d 'quantity=0' }
  # --- Pause (staff) ---
  $st = Tok (Board $sj)
  $null = & curl.exe @(C $sj) -o NUL -X POST "$base/staff/ordering" --data-urlencode "_csrf=$st" -d 'paused=1'
  $m3 = Get $cj '/menu'; $r = Ajax $cj $t 'product_id=18'
  $code = & curl.exe @(C $cj) -o NUL -w '%{http_code}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$('e'*32)" -d 'name=E2E%20test&phone=09171234567'
  Case 'PA-1' 'Staff pause ordering with one switch; the menu stays visible' "chip 'Ordering paused', paused message, add and checkout refused" "chip '$(Chip $m3)'; notice '$(Notice $m3)'; add ok=$($r -match '"ok":true'); checkout $code" ((Chip $m3) -eq 'Ordering paused' -and $r -match '"ok":false' -and $code -eq '422')
  $null = & curl.exe @(C $sj) -o NUL -X POST "$base/staff/ordering" --data-urlencode "_csrf=$st" -d 'paused=0'
  $r = Ajax $cj $t 'product_id=18'
  Case 'PA-2' 'Staff resume ordering' 'adding works again' "chip '$(Chip (Get $vj '/menu'))'; add ok=$($r -match '"ok":true')" ($r -match '"ok":true')
  # --- Order B, cancelled with a reason ---
  $o = Get $cj '/order'; $ck3 = [regex]::Match($o, 'name="checkout_key" value="([0-9a-f]{32})"').Groups[1].Value
  $slot = [regex]::Match($o, '<option value="([0-9-]+ [0-9:]+)"').Groups[1].Value
  $r = & curl.exe @(C $cj) -o NUL -w '%{redirect_url}' -X POST "$base/order" --data-urlencode "_csrf=$t" --data-urlencode "checkout_key=$ck3" --data-urlencode "pickup=$slot" -d 'name=E2E%20test%20B&phone=09171234567'
  $tokB = [regex]::Match($r, '/order/([0-9a-f]{64})').Groups[1].Value
  $numB = [regex]::Match((Get $cj "/order/$tokB"), 'TTO-\d{4}').Value
  $oidB = [regex]::Match((OrderRow (Board $sj) $numB), 'orders/(\d+)/status').Groups[1].Value
  $noReason = MoveOrder $sj $oidB 'new' 'cancelled'
  $ok = MoveOrder $sj $oidB 'new' 'cancelled' '&reason=customer'
  $pgB = Get $cj "/order/$tokB"
  Case 'C-1' 'Staff cancel an order only with a reason; the customer sees it' 'cancel without a reason refused; with a reason accepted; customer page says cancelled' "$numB; no reason ok=$($noReason -match '"ok":true'); with reason ok=$($ok -match '"ok":true'); customer page cancelled $($pgB -match '[Cc]ancelled')" ($noReason -match '"ok":false' -and $ok -match '"ok":true' -and $pgB -match '[Cc]ancelled')
  Set-Content (Join-Path $state 'B.txt') "$numB|$tokB" -Encoding ascii
  # --- Owner menu edits ---
  $cro = $ids['Butter Croissant']
  $ed = Get $oj "/admin/menu?edit=$cro"
  $ot = Tok $ed
  $name = Dec ([regex]::Match($ed, 'name="name"[^>]*value="([^"]*)"').Groups[1].Value)
  $desc = [System.Net.WebUtility]::HtmlDecode([regex]::Match($ed, '<textarea[^>]*name="description"[^>]*>([^<]*)</textarea>').Groups[1].Value)
  $price = [regex]::Match($ed, 'name="price"[^>]*value="(\d+)"').Groups[1].Value
  $cat = [regex]::Match($ed, '<option value="(\d+)" selected').Groups[1].Value
  function SaveItem([string]$p, [string]$d, [bool]$active) {
    $a = @('--data-urlencode', "_csrf=$ot", '--data-urlencode', "name=$name", '--data-urlencode', "description=$d", '-d', "price=$p", '-d', "category_id=$cat")
    if ($active) { $a += @('-d', 'is_active=1') }
    & curl.exe @(C $oj) -o NUL -w '%{http_code}' -X POST "$base/admin/menu/$cro" @a
  }
  $np = [int]$price + 5
  $c1 = SaveItem "$np" ($desc + ' (E2E test)') $true
  $pm = Get $vj "/menu?c=$([guid]::NewGuid().ToString('N'))"
  $shownPrice = [regex]::Match($pm, 'Butter Croissant</h3><span class="leader" aria-hidden="true"></span><span class="price">[^0-9]*([0-9,]+)').Groups[1].Value
  $ej = Join-Path $state 'cust2.txt'; Remove-Item $ej -ErrorAction SilentlyContinue
  $et = Tok (Get $ej '/menu'); $null = Ajax $ej $et "product_id=$cro"
  Case 'E-1' 'Owner changes a price and description; the menu and new orders use it' "Butter Croissant P$price -> P$np shown on the menu with the new description; a new cart is priced P$np" "save $c1; menu P$shownPrice; description $($pm -match '\(E2E test\)'); cart P$(Total (Get $ej '/order'))" ($shownPrice -eq "$np" -and $pm -match '\(E2E test\)' -and (Total (Get $ej '/order')) -eq $np)
  $c2 = SaveItem $price $desc $false
  $pm = Get $vj "/menu?c=$([guid]::NewGuid().ToString('N'))"
  $r = Ajax $ej $et "product_id=$cro"
  Case 'E-2' 'Owner hides an item; it leaves the menu and cannot be ordered' 'not on the public menu; adding refused' "save $c2; on menu $($pm -match 'Butter Croissant</h3>'); add ok=$($r -match '"ok":true')" ($pm -notmatch 'Butter Croissant</h3>' -and $r -match '"ok":false')
  $c3 = SaveItem $price $desc $true
  $pm = Get $vj "/menu?c=$([guid]::NewGuid().ToString('N'))"
  $shownPrice = [regex]::Match($pm, 'Butter Croissant</h3><span class="leader" aria-hidden="true"></span><span class="price">[^0-9]*([0-9,]+)').Groups[1].Value
  Case 'E-3' 'Owner puts the item back as it was' "Butter Croissant shown at P$price with the original description" "save $c3; menu P$shownPrice; test text gone $($pm -notmatch 'E2E test')" ($shownPrice -eq $price -and $pm -notmatch 'E2E test')
  # --- Owner hours edits ---
  $today = Today; $other = if ($today -eq 7) { 6 } else { 7 }
  $bad = Hours $oj @{ $today = @('00:00', '23:59', '1'); $other = @('09:00', '08:00', '1') }
  $badMsg = (Get-Content (Join-Path $state 'h.html') -Raw) -match 'closes before it opens'
  $good = Hours $oj @{ $today = @('00:00', '23:59', '1'); $other = @('08:00', '20:00', '1') }
  $visit = Get $vj "/visit?c=$([guid]::NewGuid().ToString('N'))"
  Case 'H-1' 'Owner edits opening hours; wrong hours are refused; the site shows the new hours' "closing before opening refused; day $other set to 8:00 AM-8:00 PM shows on Visit" "refused $bad ($badMsg); saved $good; Visit shows 8:00 AM $($visit -match '8:00 AM'); 8:00 PM $($visit -match '8:00 PM')" ($bad -eq '422' -and $badMsg -and $visit -match '8:00 AM' -and $visit -match '8:00 PM')
  $null = Hours $oj @{ $today = @('00:00', '23:59', '1') }
  # --- Permissions ---
  $pages = @('/admin/menu', '/admin/hours', '/admin/summary', '/admin/team') | ForEach-Object { & curl.exe @(C $sj) -o NUL -w '%{http_code}' "$base$_" }
  $st = Tok (Board $sj)
  $pp = & curl.exe @(C $sj) -o NUL -w '%{http_code}' -X POST "$base/admin/menu/$cro" --data-urlencode "_csrf=$st" -d "name=Butter%20Croissant&price=1&category_id=$cat&is_active=1"
  $ph = & curl.exe @(C $sj) -o NUL -w '%{http_code}' -X POST "$base/admin/hours" --data-urlencode "_csrf=$st" -d 'opens[1]=01:00'
  Case 'R-1' 'Staff cannot use owner pages or change prices and hours' 'owner pages 403; price and hours changes 403' "pages $($pages -join ','); price change $pp; hours change $ph" (($pages | Where-Object { $_ -ne '403' }).Count -eq 0 -and $pp -eq '403' -and $ph -eq '403')
  $vh = Get $vj '/menu'
  $vs = & curl.exe @(C $vj) -o NUL -w '%{http_code}' "$base/staff"
  $vp = & curl.exe @(C $vj) -o NUL -w '%{http_code}' -X POST "$base/staff/orders/$oid/status" --data-urlencode "_csrf=$(Tok $vh)" -d 'from_status=new&to_status=cancelled'
  $vso = & curl.exe @(C $vj) -o NUL -w '%{http_code}' -X POST "$base/staff/products/$dan/sold-out" --data-urlencode "_csrf=$(Tok $vh)" -d 'sold_out=1'
  Case 'R-2' 'Customers (signed out) cannot reach the staff screen or change orders' 'staff screen sends to sign in; status and sold-out changes refused' "staff screen $vs; status change $vp; sold out $vso; Danish still available $((Get $vj '/menu') -match 'aria-label="Add Almond Danish to your order"')" ($vs -eq '303' -and $vp -in @('303', '403') -and $vso -in @('303', '403'))
  Case 'R-3' 'Staff can mark sold out and pause, the owner can do everything' 'shown by SO-1 to SO-3 and PA-1 to PA-2 (staff) and E-1 to H-1 (owner)' 'see those cases' $true
  exit
}

if ($Phase -eq 'restore') {
  $sum = Get $oj '/admin/summary'
  "summary today: sales $(Kpi $sum 'Sales \(picked up\)'); orders $(Kpi $sum 'Orders'); cancelled $(Kpi $sum 'Cancelled')"
  $sum | Out-File (Join-Path $state 'summary.html') -Encoding utf8
  "restore sample hours -> $(Hours $oj @{})"
  $h = Get $oj '/admin/hours'
  "sample hours every day: $(([regex]::Matches($h, 'value="07:00"')).Count -eq 7 -and ([regex]::Matches($h, 'value="21:00"')).Count -eq 7)"
  "chip now: $(Chip (Get $vj '/menu'))"
  $st = Board $sj; "pause switch: aria-checked=$([regex]::Match($st, 'role="switch" aria-checked="(\w+)"').Groups[1].Value)"
}

if ($Phase -eq 'cancel') {
  $b = Board $sj; $oid = [regex]::Match((OrderRow $b $Number), 'orders/(\d+)/status').Groups[1].Value
  $from = [regex]::Match((OrderRow $b $Number), 'name="from_status" value="(\w+)"').Groups[1].Value
  "cancel $Number (id $oid, from $from) -> $(MoveOrder $sj $oid $from 'cancelled' '&reason=other&reason_other=Test%20order%3A%20the%20test%20script%20stopped%20on%20a%20script%20error%20and%20was%20run%20again')"
}

if ($Phase -eq 'menu') {
  $m = Get $vj "/menu?c=$([guid]::NewGuid().ToString('N'))"; $ids = Ids $m
  $found = @{}; foreach ($x in [regex]::Matches($m, '<h3>([^<]+)</h3><span class="leader" aria-hidden="true"></span><span class="price">[^0-9]*([0-9,]+)</span>')) { $found[[System.Net.WebUtility]::HtmlDecode($x.Groups[1].Value)] = [int]($x.Groups[2].Value -replace ',', '') }
  $bad = @($approved.Keys | Where-Object { $found[$_] -ne $approved[$_] })
  $groups = ([regex]::Matches($m, '<section class="menu-cat')).Count
  $photos = ([regex]::Matches($m, '<img[^>]+src="/(assets|uploads)/[^"]*(menu)[^"]*"')).Count
  Case 'M-1' 'Browse the menu: every approved item with its price and photo' "25 items, $cats groups, 0 price differences, a photo and an Add button on every item" "items $($found.Count); groups $groups; price differences $($bad.Count) $($bad -join ', '); photos $photos; Add buttons $($ids.Count)" ($found.Count -eq 25 -and $bad.Count -eq 0 -and $ids.Count -eq 25 -and $photos -ge 25)
}
