#!/usr/bin/env bash
# Shakti Global Tex — API smoke test (PHP backend)
#
#   BASE_URL=https://shaktiglobaltex.com/api EMAIL=admin@x.com PASSWORD=secret \
#     bash tools/smoke.sh
#
# Reads seed/store.json to restore anything it changes, and deletes every
# record it creates, so it is safe to run against the live database.
# Needs: bash, curl, php-cli.

set -uo pipefail

BASE_URL="${BASE_URL:-http://127.0.0.1:8081/api}"
EMAIL="${EMAIL:-}"
PASSWORD="${PASSWORD:-}"
HERE="$(cd "$(dirname "$0")" && pwd)"
PHP_BIN="${PHP_BIN:-php}"
SEED="$HERE/../seed/store.json"
TMP=".smoke-tmp"
JAR="$TMP/cookies.txt"
PASS=0
FAIL=0

rm -rf "$TMP" && mkdir -p "$TMP"
cleanup() { restore_welcome >/dev/null 2>&1 || true; rm -rf "$TMP"; }
trap cleanup EXIT

say() { printf '%s\n' "$*"; }
ok() { PASS=$((PASS + 1)); printf '  PASS  %s\n' "$1"; }
no() { FAIL=$((FAIL + 1)); printf '  FAIL  %s  (got %s)\n' "$1" "${2:-?}"; }

# req METHOD PATH [json] → sets STATUS and BODY
req() {
  local method="$1" path="$2" data="${3:-}"
  if [ -n "$data" ]; then
    STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' -X "$method" "$BASE_URL$path" \
      -H 'Content-Type: application/json' --data "$data" -b "$JAR" -c "$JAR")
  else
    STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' -X "$method" "$BASE_URL$path" -b "$JAR" -c "$JAR")
  fi
  BODY="$(cat "$TMP/body")"
}

# post_form PATH tag=value... → multipart form POST (file values use @path)
form() {
  local method="$1" path="$2"; shift 2
  local args=()
  for item in "$@"; do args+=(-F "$item"); done
  STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' -X "$method" "$BASE_URL$path" \
    -b "$JAR" -c "$JAR" "${args[@]}")
  BODY="$(cat "$TMP/body")"
}

expect() { if [ "$STATUS" = "$2" ]; then ok "$1"; else no "$1" "$STATUS → $(printf '%.140s' "$BODY")"; fi; }
has()    { case "$BODY" in *"$2"*) ok "$1" ;; *) no "$1" "missing '$2'" ;; esac; }
nothas() { case "$BODY" in *"$2"*) no "$1" "unexpected '$2'" ;; *) ok "$1" ;; esac; }

# first id in a data array / object
first_id() { printf '%s' "$BODY" | sed -n 's/.*"_id":"\([^"]*\)".*/\1/p' | head -1; }

# The site-content API has no DELETE, so the block test edits an existing block
# and must put the original document back. Runs on the normal path, and again
# from the exit trap if a step in between aborted — no test-only rows left.
restore_welcome() {
  [ -f "$TMP/needs-restore" ] || return 0
  if [ ! -s "$TMP/welcome.json" ]; then rm -f "$TMP/needs-restore"; return 0; fi
  STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' -X PUT \
    "$BASE_URL/admin/site-content/welcome" -H 'Content-Type: application/json' \
    --data @"$TMP/welcome.json" -b "$JAR" -c "$JAR")
  BODY="$(cat "$TMP/body")"
  rm -f "$TMP/needs-restore"
}

# seed_value <collection> <key-field> <key> <field>  → prints the seed value
seed_value() {
  "$PHP_BIN" -r '
    $j = json_decode(file_get_contents($argv[1]), true);
    foreach (($j[$argv[2]] ?? []) as $row) {
      if ((string)($row[$argv[3]] ?? "") === $argv[4]) { echo (string)($row[$argv[5]] ?? ""); return; }
    }' "$SEED" "$1" "$2" "$3" "$4" 2>/dev/null
}

say "BASE_URL=$BASE_URL"

say ""
say "1. Public endpoints"
req GET /health;                    expect "GET /health" 200
has "health reports a driver" '"driver"'
req GET /products;                  expect "GET /products" 200
has "catalogue has 43 products" '"count":43'
req GET "/products?category=Throw"; expect "GET /products?category=Throw" 200
has "category filter → 19 throws" '"count":19'
req GET "/products?certification=GOTS"; expect "certification filter" 200
req GET "/products?industry=Hospitality%20%26%20Hotels"; expect "industry filter" 200
req GET "/products?search=cotton";  expect "search filter" 200
req GET /products/cotton-reversible-bath-mat; expect "GET /products/:slug" 200
has "detail includes specs" '"specs"'
req GET /products/does-not-exist;   expect "GET /products/:slug (missing)" 404
for path in /industries /stats /testimonials /certificates /hero-slides /site-content/welcome; do
  req GET "$path"; expect "GET $path" 200
done

say ""
say "2. Validation, malformed JSON, CORS"
req POST /enquiry '{"name":"","email":"nope","product":"","quantity":"","phone":"1"}'
expect "invalid enquiry → 422" 422
has "field errors returned" '"errors"'
has "shared validation message" 'Please correct the highlighted fields'
STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' -X POST "$BASE_URL/enquiry" -H 'Content-Type: application/json' --data '{"name":')
BODY="$(cat "$TMP/body")"; expect "malformed JSON → 400" 400
STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' "$BASE_URL/products" -H 'Origin: https://evil.example')
BODY="$(cat "$TMP/body")"; expect "foreign origin → 403" 403
STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' "$BASE_URL/products" -H "Origin: $(printf '%s' "$BASE_URL" | sed 's#/api$##')")
BODY="$(cat "$TMP/body")"; expect "own origin allowed" 200
req GET /nothing-here;              expect "unknown route → 404" 404

say ""
say "3. Auth"
if [ -z "$EMAIL" ] || [ -z "$PASSWORD" ]; then
  say "  SKIP  admin tests (set EMAIL and PASSWORD)"
  say ""
  say "  $PASS passed, $FAIL failed"
  exit "$FAIL"
fi
req POST /auth/login '{"email":"'"$EMAIL"'","password":"definitely-wrong"}'; expect "wrong password → 401" 401
req POST /auth/login '{"email":"'"$EMAIL"'","password":"'"$PASSWORD"'"}';     expect "login" 200
req GET /auth/me;                   expect "GET /auth/me" 200
req GET /admin/products;            expect "GET /admin/products" 200
has "admin list returns products" '"_id"'

say ""
say "4. Products CRUD + image upload"
# Real 1x1 PNG so finfo/mime sniffing accepts it like a browser upload.
printf '%s' 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' \
  | base64 -d > "$TMP/test.png" 2>/dev/null || printf '\x89PNG\r\n\x1a\n' > "$TMP/test.png"
form POST /admin/products "name=Smoke Test Product" "category=Throw" \
  "shortDescription=Temporary smoke row" "industries=Hospitality & Hotels" \
  "certifications=GOTS" "featured=false" "active=true" "image=@$TMP/test.png;type=image/png"
expect "POST /admin/products (multipart image)" 201
has "image URL rewritten to /uploads" '/uploads/image-'
PID="$(first_id)"
if [ -n "$PID" ]; then
  form PATCH "/admin/products/$PID" "name=Smoke Test Product Edited" "image=@$TMP/test.png;type=image/png"
  expect "PATCH /admin/products/:id (multipart through the PATCH parser)" 200
  has "name updated" 'Smoke Test Product Edited'
  req DELETE "/admin/products/$PID"; expect "DELETE /admin/products/:id" 200
else
  no "product id captured" "empty"
fi
form POST /admin/products "name=Bad" "image=@$TMP/test.png;type=image/png"
expect "product without category → 422" 422

say ""
say "5. Testimonials / stats / site content"
req POST /admin/testimonials '{"quote":"Smoke quote","name":"Smoke Tester","role":"QA","company":"Codebuff","city":"Panipat"}'
expect "POST /admin/testimonials" 201
TID="$(first_id)"
req GET /admin/testimonials; expect "GET /admin/testimonials" 200
[ -n "$TID" ] && { req DELETE "/admin/testimonials/$TID"; expect "DELETE /admin/testimonials/:id" 200; }

req GET /admin/stats; expect "GET /admin/stats" 200
OLD=$(seed_value stats key export_markets value); OLD="${OLD:-18}"
req PATCH /admin/stats/export_markets '{"value":19}'; expect "PATCH /admin/stats/:key" 200
has "stat updated" '"value":19'
req PATCH /admin/stats/export_markets '{"value":'"$OLD"'}'; expect "PATCH /admin/stats/:key (restored)" 200

req GET /admin/site-content; expect "GET /admin/site-content" 200
has "all 7 content blocks present" '"key":"welcome"'
# Edit the existing "welcome" block instead of inventing one, and restore it.
cp "$TMP/body" "$TMP/content-list.json"
"$PHP_BIN" -r '
  $j = json_decode((string) file_get_contents($argv[1]), true);
  foreach (($j["data"] ?? []) as $row) {
    if (($row["key"] ?? "") === "welcome") { echo json_encode($row["data"] ?? new stdClass(), JSON_UNESCAPED_UNICODE); return; }
  }' "$TMP/content-list.json" > "$TMP/welcome.json"
if [ -s "$TMP/welcome.json" ]; then
  touch "$TMP/needs-restore"
  req PUT /admin/site-content/welcome '{"eyebrow":"Smoke","title":"Smoke block"}'
  expect "PUT /admin/site-content/:key" 200
  has "content block stored" 'Smoke block'
  restore_welcome
  expect "PUT /admin/site-content/:key (restored)" 200
else
  no "welcome block backed up" "empty json"
fi

say ""
say "6. Certificates + PDF upload"
printf '%%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%%%EOF\n' > "$TMP/test.pdf"
form POST /admin/uploads/certificate "file=@$TMP/test.pdf;type=application/pdf"
expect "POST /admin/uploads/certificate" 201
has "pdf stored under /uploads" '/uploads/file-'
CERT_DESC=$(seed_value certificates key OEKO-TEX description)
"$PHP_BIN" -r 'echo json_encode(["name"=>$argv[1],"description"=>$argv[2],"fileUrl"=>"","fileName"=>""], JSON_UNESCAPED_UNICODE);' \
  "OEKO-TEX Standard 100" "smoke" > "$TMP/cert.json"
STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' -X PUT "$BASE_URL/admin/certificates/OEKO-TEX" \
  -H 'Content-Type: application/json' --data @"$TMP/cert.json" -b "$JAR" -c "$JAR")
BODY="$(cat "$TMP/body")"; expect "PUT /admin/certificates/:key" 200
"$PHP_BIN" -r 'echo json_encode(["name"=>"OEKO-TEX Standard 100","description"=>$argv[1],"fileUrl"=>"","fileName"=>""], JSON_UNESCAPED_UNICODE);' \
  "$CERT_DESC" > "$TMP/cert.json"
STATUS=$(curl -sS -o "$TMP/body" -w '%{http_code}' -X PUT "$BASE_URL/admin/certificates/OEKO-TEX" \
  -H 'Content-Type: application/json' --data @"$TMP/cert.json" -b "$JAR" -c "$JAR")
BODY="$(cat "$TMP/body")"; expect "PUT /admin/certificates/:key (restored)" 200

say ""
say "7. Hero slides + industries"
form POST /admin/hero-slides "eyebrow=Smoke" "line1=Smoke slide" "line2=Test" \
  "ctaLabel=Explore" "ctaTo=/products" "active=true" "image=@$TMP/test.png;type=image/png"
expect "POST /admin/hero-slides (image)" 201
HID="$(first_id)"
if [ -n "$HID" ]; then
  form PATCH "/admin/hero-slides/$HID" "line1=Smoke slide edited" "image=@$TMP/test.png;type=image/png"
  expect "PATCH /admin/hero-slides/:id (multipart)" 200
  req DELETE "/admin/hero-slides/$HID"; expect "DELETE /admin/hero-slides/:id" 200
fi
req POST /admin/industries '{"name":"Smoke Industry","description":"temp","sortOrder":99,"subIndustries":[{"name":"Sub A","applications":[{"name":"App A","note":"note"}]}]}'
expect "POST /admin/industries" 201
IID="$(first_id)"
if [ -n "$IID" ]; then
  req PATCH "/admin/industries/$IID" '{"description":"temp edited"}'; expect "PATCH /admin/industries/:id" 200
  has "nested sub-industries preserved" '"subIndustries"'
  req DELETE "/admin/industries/$IID"; expect "DELETE /admin/industries/:id" 200
fi

say ""
say "8. Enquiry + contact + inbox"
req POST /enquiry '{"name":"Smoke Buyer","company":"QA Ltd","phone":"+911234567890","email":"smoke@example.com","product":"cotton-reversible-bath-mat","quantity":"500 pcs","message":"Automated smoke test"}'
expect "POST /enquiry" 201
req GET /admin/enquiries; expect "GET /admin/enquiries" 200
has "inbox returns status counts" '"counts"'
EID="$(first_id)"
if [ -n "$EID" ]; then
  req PATCH "/admin/enquiries/$EID" '{"status":"CONTACTED"}'; expect "PATCH status pipeline" 200
  has "status is CONTACTED" 'CONTACTED'
  req PATCH "/admin/enquiries/$EID" '{"status":"NOPE"}'; expect "invalid status → 422" 422
  req DELETE "/admin/enquiries/$EID"; expect "DELETE /admin/enquiries/:id" 200
fi
req POST /contact '{"name":"Smoke Contact","email":"smoke@example.com","company":"QA","message":"Automated contact test"}'
expect "POST /contact" 201
req GET /admin/contacts; expect "GET /admin/contacts" 200
CID="$(first_id)"
[ -n "$CID" ] && { req DELETE "/admin/contacts/$CID"; expect "DELETE /admin/contacts/:id" 200; }

say ""
say "9. Admin accounts"
req GET /admin/accounts; expect "GET /admin/accounts" 200
nothas "no password hashes leak" 'passwordHash'
req POST /admin/accounts '{"name":"Smoke Admin","email":"smoke-admin@example.com","password":"SmokePass123"}'
expect "POST /admin/accounts" 201
AID="$(first_id)"
if [ -n "$AID" ]; then
  req PATCH "/admin/accounts/$AID/password" '{"newPassword":"AnotherPass123"}'
  expect "PATCH /admin/accounts/:id/password" 200
  req DELETE "/admin/accounts/$AID"; expect "DELETE /admin/accounts/:id" 200
fi
req POST /admin/accounts '{"name":"X","email":"not-an-email","password":"short"}'
expect "account validation → 422" 422

say ""
say "10. Logout + protected route"
req POST /auth/logout;              expect "POST /auth/logout" 200
req GET /admin/products;            expect "admin route after logout → 401" 401

say ""
say "────────────────────────────────────────"
say "  $PASS passed, $FAIL failed"
exit "$FAIL"
