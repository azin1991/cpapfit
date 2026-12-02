#!/bin/sh
# Checks contact-submit.php with a local PHP server; mail() writes to a file instead of sending.
# Run: sh tests/contact-submit.sh   (needs php: brew install php)
set -e
cd "$(dirname "$0")/.."
T=$(mktemp -d); trap 'kill $PID 2>/dev/null; rm -rf "$T"' EXIT
printf '#!/bin/sh\ncat >> %s/mail.txt\n' "$T" > "$T/sendmail"; chmod +x "$T/sendmail"
php -d sendmail_path="$T/sendmail" -d sys_temp_dir="$T" -S 127.0.0.1:8799 -t src/static >"$T/server.log" 2>&1 & PID=$!
sleep 1
post() { curl -s -o /dev/null -w '%{http_code}' -X POST http://127.0.0.1:8799/contact-submit.php "$@"; }
check() { [ "$1" = "$2" ] && echo "ok   $3" || { echo "FAIL $3 (got $1, want $2)"; cat "$T/server.log"; exit 1; }; }

check "$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:8799/contact-submit.php)" 405 "GET refused"
check "$(post -d name=A -d email=bad -d message=Hi)" 422 "bad email refused"
check "$(post -d name=A -d email=a@b.co -d message=Hi -d website=spam)" 200 "honeypot answers ok"
[ ! -f "$T/mail.txt" ] && echo "ok   honeypot sends nothing" || { echo "FAIL honeypot sent mail"; exit 1; }
check "$(post --data-urlencode 'name=陳大文' -d email=a@b.co -d location='Richmond Hill' -d message=Hi)" 200 "valid message sent"
grep -q '^To: supportrh@cpapfit.ca' "$T/mail.txt" && echo "ok   Richmond Hill goes to supportrh@" || { echo "FAIL wrong recipient"; cat "$T/mail.txt"; exit 1; }
check "$(post --data-urlencode $'name=X\r\nBcc: evil@x.com' -d email=a@b.co -d message=Hi)" 200 "header injection attempt"
grep -qi '^Bcc:' "$T/mail.txt" && { echo "FAIL Bcc header injected"; exit 1; } || echo "ok   no injected header"
grep -q '^To: support@cpapfit.ca' "$T/mail.txt" && echo "ok   missing location goes to Downtown" || { echo "FAIL default recipient"; exit 1; }
for i in 1 2 3; do post -d name=A -d email=a@b.co -d message=Hi >/dev/null; done
check "$(post -d name=A -d email=a@b.co -d message=Hi)" 429 "6th message in an hour refused"
echo "All checks passed."
