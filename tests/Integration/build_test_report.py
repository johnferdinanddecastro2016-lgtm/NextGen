from pathlib import Path
from collections import Counter, defaultdict
from datetime import datetime
from xml.sax.saxutils import escape
import csv
import json
import re
import struct
import xml.etree.ElementTree as ET
import zipfile

ROOT = Path(__file__).resolve().parents[2]
QA = ROOT / 'storage/app/qa-20261112'
cases = []


def human(value):
    return re.sub(r'\s+', ' ', value.replace('test_', '', 1).replace('_', ' ')).strip().capitalize()


def source_details(file, name):
    path = Path(file.replace('\\', '/'))
    if not path.is_file():
        return 'Run the named executable test with its factory fixtures.', '', ''
    source = path.read_text(encoding='utf-8-sig')
    method = name.split(' with data set')[0]
    match = re.search(r'function\s+' + re.escape(method) + r'\s*\(', source)
    if not match:
        return 'Run the named executable test with its factory fixtures.', '', ''
    line = source[:match.start()].count('\n') + 1
    remaining = source[match.start():]
    next_method = re.search(r'\n    (?:public|private|protected) function ', remaining[10:])
    body = remaining[:next_method.start() + 10] if next_method else remaining
    actions = re.findall(r'\$this->(?:actingAs\([^;]+?\)->)?(getJson|postJson|putJson|patchJson|deleteJson|get|post|put|patch|delete|call)\(([^;\n]+)', body)
    steps = ['Arrange the isolated users/resources and prerequisites in this test.']
    for action, detail in actions[:5]:
        steps.append(action.upper() + ' ' + detail[:150])
    if len(steps) == 1:
        steps.append('Execute the described model/service, command, or rendered component action.')
    steps.append('Check the response, data changes and side-effect assertions.')
    roles = list(dict.fromkeys(re.findall(r"'role'\s*=>\s*'([^']+)'", body)))
    data = 'Roles: ' + ', '.join(roles) if roles else 'Factory/generated test fixtures; see cited source for exact payload.'
    return '\n'.join(f'{i + 1}. {step}' for i, step in enumerate(steps)), data, f'{path.name}:{line}'


def review_note(name):
    if 'future_booking' in name or 'future_reservations' in name:
        return 'Specification drift: older test expects Available for a future confirmed booking; current requirement displays Booked. Date overlap must still be enforced.'
    if 'reschedule_and_cancel_notify' in name:
        return 'Specification drift: user notifications are now confirmation-only, once per booking.'
    if 'notification_history_without' in name:
        return 'UI expectation drift: Email transport/SMS provider panels were deliberately removed at the user request.'
    if 'active_staff_can_open' in name:
        return 'UI expectation drift: New booking was deliberately removed from the staff dashboard.'
    if 'login_opens' in name or 'registration_creates' in name:
        return 'Authentication expectation drift: customer login now requires emailed OTP before authentication and redirects to Book now.'
    if 'user_browses_rooms' in name:
        return 'Navigation expectation drift: customer Book now replaces the older reservation-lookup action.'
    if 'unconfirmed_or_closed' in name:
        return 'Review response contract: pending-booking payment is rejected with the current wait-for-confirmation message. The old test expects a different response.'
    return 'Review the old payment-first scenario against the current confirm-first, then pay requirement. Do not treat this failing old scenario as a release pass.'


tree = ET.parse(QA / 'phpunit-final.xml')
suite = tree.getroot().find('testsuite')
for index, test in enumerate(tree.iter('testcase'), 1):
    failed = test.find('failure')
    error = test.find('error')
    skipped = test.find('skipped')
    status = 'ERROR' if error is not None else 'FAIL' if failed is not None else 'NOT EXECUTED' if skipped is not None else 'PASS'
    issue = error if error is not None else failed
    details = ''.join(issue.itertext()) if issue is not None else ''
    detail_lines = [line.strip() for line in details.splitlines() if line.strip()]
    useful = [line for line in detail_lines if not line.startswith(('C:\\', 'Tests\\'))]
    actual = f'{test.get("assertions", "0")} assertions satisfied.' if status == 'PASS' else '\n'.join(useful[:3])[:800]
    if len(actual) > 500 and '<!DOCTYPE' in actual:
        actual = '\n'.join(useful[-8:])[:650]
    name = test.get('name', '')
    steps, data, evidence = source_details(test.get('file', ''), name)
    cases.append({'id': f'PHP-{index:03}', 'module': test.get('classname', '').split('.')[-1], 'title': human(name), 'preconditions': data, 'steps': steps, 'expected': human(name) + '.', 'actual': actual, 'status': status, 'evidence': 'phpunit-final.xml; ' + evidence, 'notes': review_note(name) if status != 'PASS' else ''})

frontend = json.loads((QA / 'frontend-final.json').read_text(encoding='utf-8'))
for file_result in frontend['testResults']:
    for test in file_result.get('assertionResults', []):
        cases.append({'id': f'JS-{sum(c["id"].startswith("JS-") for c in cases) + 1:03}', 'module': Path(file_result['name']).name, 'title': test['fullName'], 'preconditions': 'JSDOM; isolated DOM fixtures, controlled timers and mocked fetch where applicable.', 'steps': '1. Render the fixture/component.\n2. Perform the interaction named in this case.\n3. Advance controlled timers or resolve mocked responses as needed.\n4. Check DOM and network assertions.', 'expected': test['fullName'] + '.', 'actual': 'All frontend assertions satisfied.' if test['status'] == 'passed' else str(test.get('failureMessages', []))[:700], 'status': 'PASS' if test['status'] == 'passed' else 'FAIL', 'evidence': 'frontend-final.json; ' + Path(file_result['name']).name, 'notes': ''})

browser_sets = []
for name in ['browser-results.json', 'browser-extra-results.json', 'browser-retest-results.json']:
    path = QA / name
    if not path.exists():
        continue
    data = json.loads(path.read_text())
    browser_sets.append((name, data))
    for case in data['results']:
        note = ''
        if case['id'] == 'BR-008' and case['status'] != 'PASS':
            note = 'Browser harness scroll/click synchronization failure; actual pointer coordinates were corrected. EX-002 repeats Next/Previous successfully. Preserve this initial result as evidence.'
        if case['id'] == 'EX-017' and case['status'] != 'PASS':
            note = 'Fixture prerequisite failure: default resort contact fields were blank, so native required validation correctly blocked submit. RT-001 fills the required contacts and repeats save.'
        cases.append({'id': case['id'], 'module': 'Browser / actual Edge', 'title': case['title'], 'preconditions': 'Isolated SQLite, local SMTP sink, seeded QA roles; no real customers or credentials.', 'steps': '\n'.join(f'{i + 1}. {step}' for i, step in enumerate(case['steps'])), 'expected': case['expected'], 'actual': str(case['actual'])[:850], 'status': case['status'], 'evidence': name + '; screenshots where captured', 'notes': note})

blocked = [
    ('LIVE-01', 'Real Gmail OTP inbox delivery', 'Use an explicitly authorized live test recipient and real sender credentials; complete customer login and inspect Inbox/Spam.', 'OTP arrives at the real mailbox and permits login once.', 'Not executed: this audit uses notification fakes and a local SMTP sink; live mailbox acceptance is not proved.'),
    ('LIVE-02', 'Real Gmail booking confirmation and payment request', 'Confirm a booking for an explicitly authorized live recipient.', 'One confirmation email reaches the actual inbox with correct GCash/bank instructions.', 'Not executed: no live customer was emailed during the audit.'),
    ('LIVE-03', 'Twilio SMS delivery', 'Use enabled Twilio credentials and an authorized phone number.', 'Provider reports delivered, not merely accepted.', 'Not executed: optional paid service; no live credentials or delivery recipient used.'),
    ('LIVE-04', 'PayMongo live transaction and public webhook', 'Use merchant-approved live credentials, public HTTPS webhook and a permitted payment.', 'Actual paid event credits the correct booking exactly once.', 'Not executed: live money movement and public hosting are outside the isolated audit.'),
    ('LIVE-05', 'Public domain, public TLS and external customer access', 'Deploy to an agreed public domain and check external devices/networks.', 'Public HTTPS and externally reachable email links work.', 'Not executed: public hosting/domain was explicitly deferred earlier.'),
    ('LIVE-06', 'Load/stress and long-duration operation', 'Agree concurrency, production-like environment and performance thresholds; run sustained workload.', 'Meets approved latency, failure and capacity limits.', 'Not executed: no agreed load target or production capacity supplied.'),
    ('LIVE-07', 'Independent Chrome Firefox Safari and real-device matrix', 'Repeat critical workflows on each supported browser/device.', 'Equivalent workflow behavior and layout.', 'Not executed: Edge desktop/mobile emulation was used; no claim is made for unrun browsers or physical devices.'),
    ('LIVE-08', 'Human screen-reader and complete accessibility audit', 'Use a screen reader and keyboard-only workflow with human review.', 'All controls have understandable names, focus and announcements.', 'Not executed as a full accessibility certification; DOM/keyboard-control checks are narrower.'),
]
for id, title, steps, expected, actual in blocked:
    cases.append({'id': id, 'module': 'External / separate acceptance', 'title': title, 'preconditions': 'Authorized live credentials, recipient/environment or specialist review as described.', 'steps': steps, 'expected': expected, 'actual': actual, 'status': 'NOT EXECUTED', 'evidence': 'Scope and isolation record', 'notes': 'Do not convert to PASS without performing the stated live/specialist check.'})

columns = ['id', 'module', 'title', 'preconditions', 'steps', 'expected', 'actual', 'status', 'evidence', 'notes']
with (ROOT / 'NextGen_Test_Cases.csv').open('w', newline='', encoding='utf-8-sig') as handle:
    writer = csv.DictWriter(handle, fieldnames=columns)
    writer.writeheader(); writer.writerows(cases)

inventory = []
for source, data in browser_sets:
    for page in data.get('controls', []):
        for control in page['items']:
            inventory.append({'role': page['role'], 'page': page['path'], **control, 'evidence': source, 'scope': 'DOM INVENTORIED; not proof that this individual control was clicked. See browser/functional cases.'})
if inventory:
    with (ROOT / 'NextGen_UI_Control_Inventory.csv').open('w', newline='', encoding='utf-8-sig') as handle:
        writer = csv.DictWriter(handle, fieldnames=list(inventory[0]))
        writer.writeheader(); writer.writerows(inventory)

routes = json.loads((QA / 'routes.json').read_text(encoding='utf-8-sig'))
status_counts = Counter(case['status'] for case in cases)
module_counts = defaultdict(Counter)
for case in cases:
    module_counts[case['module']][case['status']] += 1

W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main'
parts = []
media = []


def paragraph(text='', style=None, bold=False, size=20, color=None):
    properties = f'<w:pStyle w:val="{style}"/>' if style else ''
    run = ('<w:b/>' if bold else '') + f'<w:sz w:val="{size}"/>' + (f'<w:color w:val="{color}"/>' if color else '')
    lines = str(text).split('\n')
    content = '<w:br/>'.join(f'<w:t xml:space="preserve">{escape(line)}</w:t>' for line in lines)
    return f'<w:p><w:pPr>{properties}<w:spacing w:after="70"/></w:pPr><w:r><w:rPr>{run}</w:rPr>{content}</w:r></w:p>'


def heading(text, level=1):
    parts.append(paragraph(text, f'Heading{level}', True, 30 if level == 1 else 24, '17365D'))


def table(headers, rows, widths):
    xml = '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblBorders>'
    for edge in ['top', 'left', 'bottom', 'right', 'insideH', 'insideV']:
        xml += f'<w:{edge} w:val="single" w:sz="4" w:color="D5DFEA"/>'
    xml += '</w:tblBorders><w:tblCellMar><w:top w:w="75" w:type="dxa"/><w:left w:w="80" w:type="dxa"/><w:bottom w:w="75" w:type="dxa"/><w:right w:w="80" w:type="dxa"/></w:tblCellMar></w:tblPr><w:tblGrid>'
    xml += ''.join(f'<w:gridCol w:w="{width}"/>' for width in widths) + '</w:tblGrid>'
    for index, row in enumerate([headers] + list(rows)):
        xml += '<w:tr>' + ('<w:trPr><w:tblHeader/></w:trPr>' if index == 0 else '')
        for position, text in enumerate(row):
            fill = '17365D' if index == 0 else ('F2F6FA' if index % 2 == 0 else 'FFFFFF')
            if index and str(text) in ['FAIL', 'ERROR']:
                fill = 'FCE4D6'
            if index and str(text) == 'PASS':
                fill = 'E2F0D9'
            if index and str(text) == 'NOT EXECUTED':
                fill = 'FFF2CC'
            xml += f'<w:tc><w:tcPr><w:tcW w:w="{widths[position]}" w:type="dxa"/><w:shd w:fill="{fill}"/><w:vAlign w:val="top"/></w:tcPr>'
            xml += paragraph(text, bold=index == 0, size=17, color='FFFFFF' if index == 0 else '172B4D') + '</w:tc>'
        xml += '</w:tr>'
    return xml + '</w:tbl>' + paragraph()


def page_break():
    parts.append('<w:p><w:r><w:br w:type="page"/></w:r></w:p>')


parts.append(paragraph('NEXTGEN PASCUAL RESORT', bold=True, size=38, color='17365D'))
parts.append(paragraph('System Test Cases and Actual Results', bold=True, size=32, color='2563EB'))
parts.append(paragraph('Execution date: 12 November 2026 | Asia/Manila\nPrepared from executed PHPUnit, frontend and browser evidence.'))
parts.append(paragraph('Release assessment: REVIEW REQUIRED', bold=True, size=26, color='B91C1C'))
parts.append(paragraph('The available full backend suite is not green: 23 failures and 3 errors remain. Several older expectations conflict with the user-approved current workflow. These are reported, not silently deleted or counted as passed. The current-workflow acceptance subset is 45/45 passing.'))
parts.append(paragraph('This is not a claim of exhaustive execution of every possible input, physical device, external integration, or every individually inventoried control. Each executed case and each unexecuted scope item is explicitly labeled.'))

heading('1. Execution summary')
summary = [
    ['Full backend suite (includes current acceptance subset)', suite.get('tests'), str(int(suite.get('tests')) - int(suite.get('failures')) - int(suite.get('errors'))), suite.get('failures'), suite.get('errors'), 'phpunit-final.xml'],
    ['Current-workflow acceptance subset (not additional to full suite)', '45', '45', '0', '0', 'current-acceptance-final.xml'],
    ['Frontend suite', str(frontend['numTotalTests']), str(frontend['numPassedTests']), str(frontend['numFailedTests']), '0', 'frontend-final.json'],
]
for source, data in browser_sets:
    summary.append([source, str(len(data['results'])), str(sum(r['status'] == 'PASS' for r in data['results'])), str(sum(r['status'] != 'PASS' for r in data['results'])), '0', 'Screenshots + JSON'])
parts.append(table(['Layer / run', 'Cases', 'Pass', 'Fail', 'Error', 'Evidence'], summary, [5200,900,900,900,900,4800]))
parts.append(paragraph(f'Executed test instances: {sum(c["status"] != "NOT EXECUTED" for c in cases)}. Separate live/specialist cases not executed: {len(blocked)}. Rendered control inventory: {len(inventory)} entries across pages and roles. Route inventory: {len(routes)} routes. Repeated controls across pages/roles are intentionally retained for traceability.'))
parts.append(paragraph('Browser initial BR-008 and detailed EX-017 are preserved as failed initial audit steps. BR-008 is retested by EX-002 after fixing pointer/scroll synchronization in the browser harness. EX-017 is retested by RT-001 with the required contact fixture data. Refer to those actual retest outcomes; a harness/setup failure is not automatically a production defect.'))

heading('2. Environment and data isolation')
for text in [
    'PHP: 8.3.33 CLI; Laravel: 13.40.0; PHPUnit: 12.5.43; Vitest: 5.1.x; actual Microsoft Edge via Chrome DevTools Protocol.',
    'Backend tests: SQLite :memory:, fake/array mail, isolated test fixtures and HTTP fakes. Existing feature/unit tests were executed without rewriting their assertions.',
    'Browser tests: dedicated SQLite audit.sqlite and isolated storage directory under storage/app/qa-20261112; local server on 127.0.0.1:8014; separate headless browser profile on port 9224.',
    'Browser mail: local SMTP sink on 127.0.0.1:1026. OTP and confirmation messages were captured locally. No real Gmail, customer mailbox, SMS recipient or payment account was used.',
    'Browser server runs the normal web middleware with a local environment and actual CSRF/session handling; it ignores the live Vite hot file and uses compiled assets.',
    'Screens checked include owner, manager, staff, customer and guest views; desktop 1440x1000 and mobile emulation 390x844. No claim is made for untested physical devices.',
    'No real passwords, App Passwords, or API keys are included in this report. QA credentials and generated data are test-only.',
]:
    parts.append(paragraph('• ' + text))

heading('3. Current acceptance process used as the reference')
for text in [
    'Customer email/password is validated, a 6-digit email OTP is required before login, and successful OTP verifies account email. OTP expires after 5 minutes, is session-bound, and has attempt/resend limits.',
    'Customer Book now is restricted to role user. The booking uses that account email and begins Pending. Admin/staff use their own reservation-management module.',
    'Admin/staff may confirm an unpaid Pending booking. Confirmation sends the customer a booking-confirmed notification; GCash/bank confirmation emails request payment and include configured instructions.',
    'Customer in-app notification is created once per confirmed booking. Pending/saved/rescheduled records do not create extra customer notices.',
    'Required payment is enforced before check-in/check-out/completion. Customer payment submission waits for confirmation, and transfer proof remains pending until staff/provider verification.',
    'Upcoming confirmed stays affect Booked status; overlapping inventory is checked by dates and units. Cancellation can release resources without deleting audit/payment history.',
    'Paginated primary lists use 10 records per page. Activity and notification-delivery filters support From/To dates and retain filters during pagination.',
    'All gallery pictures are included, with automatic change every 2 seconds, arrows, thumbnails and pause/play. New gallery uploads append; per-image type/size limits still apply.',
]:
    parts.append(paragraph('• ' + text))

heading('4. Failures, errors and scope gaps')
failure_cases = [c for c in cases if c['status'] in ['FAIL','ERROR']]
parts.append(table(['Case', 'Observed result', 'Assessment / next action'], [[c['id']+'\n'+c['title'], c['actual'][:500], c['notes'] or 'Investigate against the current approved requirement.'] for c in failure_cases], [4300,5200,5100]))
parts.append(paragraph('The 3 backend errors occur in old checkout-failure tests that expect a Payment row after attempting payment on a still-Pending booking. The current process rejects that earlier step. Update the old scenario prerequisites to a Confirmed booking only after requirements review; do not weaken payment or authorization rules to force a green suite.'))
parts.append(paragraph('The two initial frontend failures were JSDOM harness limitations: matchMedia was missing. A standard test setup was added. All 27 frontend tests passed on rerun. Two new acceptance/frontend test arrangements were corrected for deterministic timestamp/media-query state; their final results are recorded.'))
parts.append(table(['Unexecuted case', 'Required check', 'Reason / limitation'], [[id+' '+title, expected, actual] for id,title,steps,expected,actual in blocked], [4300,5000,5300]))

heading('5. Module coverage summary')
parts.append(table(['Module / test class', 'Pass', 'Fail', 'Error', 'Not executed'], [[module,str(counts['PASS']),str(counts['FAIL']),str(counts['ERROR']),str(counts['NOT EXECUTED'])] for module,counts in sorted(module_counts.items())], [9400,1300,1300,1300,1300]))

page_break()
heading('6. Executed test-case register')
parts.append(paragraph('Procedure/data for PHPUnit cases is extracted from the named executable source method and its factory prerequisites. Browser procedures are the actual scripted user actions. The linked evidence files retain full assertion output and traces. Mocked/local provider checks establish application behavior, not live provider delivery.'))
parts.append(table(['ID / scope', 'Test case', 'Preconditions and procedure', 'Expected result', 'Actual result', 'Status', 'Evidence / notes'], [[c['id']+'\n'+c['module'],c['title'],c['preconditions']+'\n'+c['steps'],c['expected'],c['actual'],c['status'],c['evidence']+('\n'+c['notes'] if c['notes'] else '')] for c in cases], [1000,2100,3300,2500,2400,1100,2200]))

page_break()
heading('7. Button, link and field inventory')
parts.append(paragraph('Every DOM button, link, input, select and textarea on each audited role/page was recorded in NextGen_UI_Control_Inventory.csv, including hidden/disabled state, required attributes and destination/form action. Inventory is not equivalent to a successful click test. Actual interactive results are in the browser cases; backend action/validation results are in the PHP cases. Controls not explicitly exercised remain an individual-action coverage gap.'))
unique_controls = {}
for item in inventory:
    key = (item['role'],item['page'],item['tag'],item['name'],item['id'],item['label'],item['href'],item['formAction'])
    unique_controls.setdefault(key,item)
parts.append(paragraph(f'Unique role/page/control combinations: {len(unique_controls)}. The full CSV preserves all {len(inventory)} captured entries.'))
parts.append(table(['Role / page', 'Control', 'Destination / form', 'State', 'Execution evidence'], [[i['role']+'\n'+i['page'],i['tag']+' '+i['type']+'\n'+(i['label'] or i['name'] or i['id'] or '(unnamed)'),str(i['href'] or i['formAction'] or ''),('visible' if i['visible'] else 'hidden')+('; required' if i['required'] else '')+('; disabled' if i['disabled'] else ''),'DOM captured; individual action only when cited in browser/functional register.'] for i in unique_controls.values()], [2700,3700,3500,1500,3200]))

heading('8. Route inventory')
parts.append(table(['Method', 'URI', 'Name / action', 'Middleware'], [[r.get('method',''),r.get('uri',''),str(r.get('name') or '')+'\n'+str(r.get('action') or ''),', '.join(r.get('middleware',[]))] for r in routes], [1500,4400,5300,2400]))

heading('9. Selected browser evidence')
selected = ['guest-home-desktop','cottage-slideshow','owner-settings-navigation','pagination-mouse-retest','customer-confirmation-notice','customer-book-now','customer-mobile','gallery-eight-photos','customer-new-booking','resort-settings-save-retest']
for name in selected:
    file = QA/'screenshots'/f'{name}.png'
    if not file.exists():
        continue
    parts.append(paragraph(name.replace('-',' ').title(), bold=True, size=22))
    blob = file.read_bytes()
    width,height = struct.unpack('>II',blob[16:24])
    scale = min(9.8/width,4.8/height)
    cx,cy = int(width*scale*914400),int(height*scale*914400)
    rid = f'rIdImage{len(media)+1}'
    media.append((rid,file.name,blob))
    parts.append(f'<w:p><w:r><w:drawing><wp:inline distT="0" distB="0" distL="0" distR="0"><wp:extent cx="{cx}" cy="{cy}"/><wp:docPr id="{len(media)}" name="{escape(name)}"/><a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic><pic:nvPicPr><pic:cNvPr id="0" name="{escape(file.name)}"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip r:embed="{rid}"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="{cx}" cy="{cy}"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>')

heading('10. Evidence and reproduction')
parts.append(paragraph('Evidence folder: storage/app/qa-20261112. Main files: phpunit-final.xml/log/testdox, current-acceptance-final.xml, frontend-final.json, browser-results.json, browser-extra-results.json, browser-retest-results.json, screenshots/, routes.json. Browser fixture messages are local QA SMTP captures, not real inbox deliveries.'))
parts.append(paragraph('Re-run PHP in an isolated environment: APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, MAIL_MAILER=array, CACHE_STORE=array, QUEUE_CONNECTION=sync; then run vendor/bin/phpunit. Frontend: npm test. Browser setup: tests/Integration/run-audit-server.ps1 plus audit-smtp.mjs and a dedicated headless Edge profile; never run these against the live database.'))
parts.append(paragraph('Added reusable coverage: CurrentSystemAcceptanceTest.php; carousel.test.js; frontend setup.js; isolated browser audit and fixture scripts. No old tests were deleted or changed to hide their failures.'))
parts.append(paragraph('Decision: do not describe the entire system as error-free. Review legacy assertions against the current process, resolve the remaining differences, explicitly execute live integration acceptance where authorized, and address any unexecuted individual-control cases before claiming full release acceptance.', bold=True, color='B91C1C'))

document = f'<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:document xmlns:w="{W}" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><w:body>'+''.join(parts)+'<w:sectPr><w:pgSz w:w="16838" w:h="11906" w:orient="landscape"/><w:pgMar w:top="650" w:right="650" w:bottom="650" w:left="650" w:header="300" w:footer="300"/><w:footerReference w:type="default" r:id="rIdFooter"/></w:sectPr></w:body></w:document>'
footer_reference = '<w:footerReference w:type="default" r:id="rIdFooter"/>'
document = document.replace(footer_reference, '').replace('<w:sectPr>', '<w:sectPr>' + footer_reference)
styles = f'<?xml version="1.0" encoding="UTF-8"?><w:styles xmlns:w="{W}"><w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="20"/></w:rPr></w:rPrDefault></w:docDefaults><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/></w:style><w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="0"/></w:pPr></w:style><w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:pPr><w:keepNext/><w:outlineLvl w:val="1"/></w:pPr></w:style></w:styles>'
rels = '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/><Relationship Id="rIdFooter" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer" Target="footer1.xml"/>' + ''.join(f'<Relationship Id="{rid}" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/{escape(name)}"/>' for rid,name,blob in media) + '</Relationships>'
content_types = '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/><Override PartName="/word/footer1.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml"/></Types>'
footer = f'<?xml version="1.0" encoding="UTF-8"?><w:ftr xmlns:w="{W}"><w:p><w:pPr><w:jc w:val="right"/></w:pPr><w:r><w:t>NextGen QA | Page </w:t></w:r><w:fldSimple w:instr="PAGE"/></w:p></w:ftr>'
target = ROOT/'NextGen_System_Test_Cases_and_Results.docx'
with zipfile.ZipFile(target,'w',zipfile.ZIP_DEFLATED) as archive:
    archive.writestr('[Content_Types].xml',content_types)
    archive.writestr('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rIdDocument" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>')
    archive.writestr('word/document.xml',document)
    archive.writestr('word/styles.xml',styles)
    archive.writestr('word/footer1.xml',footer)
    archive.writestr('word/_rels/document.xml.rels',rels)
    for rid,name,blob in media:
        archive.writestr('word/media/'+name,blob)
with zipfile.ZipFile(target) as archive:
    assert archive.testzip() is None
    for name in archive.namelist():
        if name.endswith('.xml') or name.endswith('.rels'):
            ET.fromstring(archive.read(name))
print(json.dumps({'docx':str(target),'test_cases':len(cases),'statuses':dict(status_counts),'control_inventory_entries':len(inventory),'unique_controls':len(unique_controls),'embedded_screenshots':len(media),'route_count':len(routes)},indent=2))
