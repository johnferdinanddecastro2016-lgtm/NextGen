let createdResource = null;
async function setFiles(selector, files) {
    const document = await send('DOM.getDocument');
    const node = await send('DOM.querySelector', { nodeId: document.root.nodeId, selector });
    assert.ok(node.nodeId, `File input exists: ${selector}`);
    await send('DOM.setFileInputFiles', { nodeId: node.nodeId, files });
}
const fixturePath = `${process.cwd().replaceAll('\\','/')}/storage/app/qa-20261112/isolated-storage/app/public/audit`;
try {
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable'); await send('Page.bringToFront');
    await send('Emulation.setDeviceMetricsOverride', { width:1440,height:1000,deviceScaleFactor:1,mobile:false });
    await check('EX-001','Owner login for detailed controls',['Enter QA owner credentials'],'Owner dashboard',async()=>login('owner'));
    await check('EX-002','Pagination Next and Previous mouse clicks',['Open resources','Click Next with actual pointer','Click Previous'],'Selected page changes 1 to 2 to 1',async()=>{
        await navigate('/resources'); let previous=loads; await click('nav[aria-label=Pagination] a[rel=next]'); await loaded(previous);
        assert.equal(await evaluate('document.querySelector("nav[aria-label=Pagination] [aria-current=page]").textContent.trim()'),'2');
        previous=loads; await click('nav[aria-label=Pagination] a[rel=prev]'); await loaded(previous);
        assert.equal(await evaluate('document.querySelector("nav[aria-label=Pagination] [aria-current=page]").textContent.trim()'),'1');
        await capture('pagination-mouse-retest');
    });
    await check('EX-003','Room pagination retains category filter',['Filter Room category','Click Next'],'Category stays in URL on page 2',async()=>{
        await navigate('/resources?type=Room'); const previous=loads; await click('nav[aria-label=Pagination] a[rel=next]'); await loaded(previous);
        assert.ok(await evaluate('location.search.includes("type=Room")')); assert.ok(await evaluate('location.search.includes("page=2")'));
    });
    await check('EX-004','Resource search applies query',['Search QA Room 01'],'Only matching resource appears',async()=>{
        await navigate('/resources'); await fill('[name=q]','QA Room 01'); await submit('form[method=GET]');
        assert.equal(await evaluate('document.querySelectorAll("[data-availability-list] article").length'),1);
    });
    await check('EX-005','Activity inverted dates are blocked by native validation',['Set From after To','Inspect validity'],'To date invalid',async()=>{
        await navigate('/activity-log?date_from=2026-11-12&date_to=2026-11-12'); await fill('[name=date_to]','2026-11-11');
        assert.equal(await evaluate('document.querySelector("[name=date_to]").checkValidity()'),false);
    });
    await check('EX-006','Activity page 2 preserves date range',['Open date-filtered Activity','Click Next'],'Date filter remains and page 2 appears',async()=>{
        await navigate('/activity-log?date_from=2020-01-01&date_to=2099-01-01'); const previous=loads; await click('nav[aria-label=Pagination] a[rel=next]'); await loaded(previous);
        assert.ok(await evaluate('location.search.includes("date_from=2020-01-01")')); assert.ok(await evaluate('location.search.includes("page=2")'));
    });
    await check('EX-007','Empty new-resource form requires name rate and capacity',['Open Add room','Inspect required fields'],'Incomplete form invalid',async()=>{
        await navigate('/resources/create'); assert.equal(await evaluate('document.querySelector("form[enctype]").checkValidity()'),false);
    });
    await check('EX-008','Create cottage with cover photo',['Enter name,type,rate,capacity,quantity','Choose cover image','Save'],'New cottage appears in results',async()=>{
        for(const [name,value] of Object.entries({name:'QA Browser Cottage',type:'Cottage',rate:'1800',capacity:'4',quantity:'4',description:'Browser-created cottage',status:'available'}))await fill(`[name="${name}"]`,value);
        await setFiles('#image',[`${fixturePath}/photo-1.png`]); await submit('form[enctype]');
        await navigate('/resources?q=QA%20Browser%20Cottage'); createdResource=await evaluate('document.querySelector("[data-resource-carousel]")?.dataset.resourceCarousel'); assert.ok(createdResource);
    });
    await check('EX-009','Upload six extra images without four-photo limit',['Edit newly created cottage','Choose six additional images','Save'],'Seven slideshow photos including cover',async()=>{
        assert.ok(createdResource,'Created resource prerequisite'); await navigate(`/resources/${createdResource}/edit`);
        await setFiles('#gallery',Array.from({length:6},(_,i)=>`${fixturePath}/photo-${i+2}.png`)); await submit('form[enctype]');
        await navigate(`/resources/${createdResource}`); assert.equal(await evaluate('document.querySelectorAll("[data-carousel-slide]").length'),7);
    });
    await check('EX-010','Additional gallery upload preserves earlier photos',['Edit same cottage','Upload one extra image','Save'],'Photo count increases to eight',async()=>{
        await navigate(`/resources/${createdResource}/edit`); await setFiles('#gallery',[`${fixturePath}/photo-1.png`]); await submit('form[enctype]');
        await navigate(`/resources/${createdResource}`); assert.equal(await evaluate('document.querySelectorAll("[data-carousel-slide]").length'),8); await capture('gallery-eight-photos');
    });
    await check('EX-011','Nonimage upload is rejected without losing gallery',['Edit cottage','Select a text file as gallery upload','Save'],'Validation error and eight original photos retained',async()=>{
        await writeFile(`${output}/invalid-image.txt`,'not an image'); await navigate(`/resources/${createdResource}/edit`);
        await setFiles('#gallery',[`${process.cwd().replaceAll('\\','/')}/${output}/invalid-image.txt`]); await submit('form[enctype]');
        assert.ok(await evaluate('document.body.textContent.toLowerCase().includes("image") && !!document.querySelector("[role=alert],.flash-message.error")'));
        await navigate(`/resources/${createdResource}`); assert.equal(await evaluate('document.querySelectorAll("[data-carousel-slide]").length'),8);
    });
    await check('EX-012','Delete newly created unused cottage',['Open cottage details','Click Delete','Accept confirm dialog'],'Cottage removed from search',async()=>{
        await navigate(`/resources/${createdResource}`); const previous=loads; await click(`form[action$="/resources/${createdResource}"] button`); await loaded(previous);
        await navigate('/resources?q=QA%20Browser%20Cottage'); assert.equal(await evaluate('document.querySelectorAll("[data-availability-list] article").length'),0);
    });
    await check('EX-013','Add guest form saves contact information',['Fill guest name,email,phone,address','Save guest'],'Guest appears in directory',async()=>{
        await navigate('/guests'); for(const [name,value]of Object.entries({name:'QA Browser Guest',email:'qa-browser-guest@example.test',phone:'09171111111',address:'QA Manila'}))await fill(`#guest-${name}`,value);
        await submit('form[action$="/guests"][method=POST]'); assert.ok(await evaluate('document.body.textContent.includes("QA Browser Guest")'));
    });
    await check('EX-014','Guest search finds saved contact',['Search exact guest name'],'Matching guest appears',async()=>{
        await navigate('/guests?q=QA%20Browser%20Guest'); assert.ok(await evaluate('document.body.textContent.includes("qa-browser-guest@example.test")'));
    });
    await check('EX-015','Notification email filter finds mail-channel records',['Open email-only notification history'],'Confirmation delivery remains visible',async()=>{
        await navigate('/notifications?channel=email'); assert.ok(await evaluate('document.body.textContent.includes("NPR-")')); await capture('notification-filter');
    });
    await check('EX-016','Report date and export controls render',['Open Reports','Inventory period/date/export controls'],'Report form available without server error',async()=>{
        assert.equal(await navigate('/reports'),200); await inventory('owner','/reports-controls'); assert.ok(await evaluate('document.querySelectorAll("input[type=date]").length>=2'));
    });
    await check('EX-017','Resort settings submit unchanged valid values',['Open Resort settings','Submit existing valid form'],'No server error after save',async()=>{
        await navigate('/settings/resort'); assert.equal(await evaluate('document.querySelector("form[action$=\\"/settings/resort\\"]").checkValidity()'),true); await submit('form[action$="/settings/resort"]'); assert.equal(documentStatus,200);
    });
    await check('EX-018','GCash account form saves entered fixture details',['Open GCash settings','Submit saved fixture values'],'GCash saved message',async()=>{
        await navigate('/settings/gcash'); await submit('form[action$="/settings/gcash"]'); assert.ok(await evaluate('document.body.textContent.toLowerCase().includes("saved")'));
    });
    await check('EX-019','Bank account form saves entered fixture details',['Submit bank fixture account details'],'Bank saved message',async()=>{
        await navigate('/settings/gcash'); await submit('form[action$="/settings/bank"]'); assert.ok(await evaluate('document.body.textContent.toLowerCase().includes("saved")'));
    });
    await logout();
    await check('EX-020','Customer can still complete OTP in a fresh session',['Login customer','Enter locally delivered OTP'],'Authenticated customer booking form',async()=>login('user'));
    await check('EX-021','Customer submits new booking request from Book now',['Select room,dates,guest details,payment method','Accept consent','Submit'],'Pending reservation summary with booking reference',async()=>{
        await navigate('/book-now'); const dates=await evaluate('(()=>{const a=new Date();a.setDate(a.getDate()+40);const b=new Date(a);b.setDate(b.getDate()+1);return[a.toISOString().slice(0,10),b.toISOString().slice(0,10)]})()');
        for(const[name,value]of Object.entries({resource_id:'2',check_in:dates[0],check_out:dates[1],guest_name:'QA Customer Online',guest_phone:'09172222222',guest_address:'QA Manila',payment_method:'bank_transfer',guests:'2'}))await fill(`[name="${name}"]`,value);
        await evaluate('document.querySelector("[name=privacy_consent]").checked=true'); await submit('form[data-booking-form]');
        assert.equal(await evaluate('location.pathname'),'/reservation'); assert.ok(await evaluate('document.body.textContent.includes("submitted") && document.body.textContent.includes("NPR-")')); await capture('customer-new-booking');
    });
    await check('EX-022','Customer My Booking includes newly submitted request',['Open My Booking'],'New pending booking appears',async()=>{
        await navigate('/my-booking'); assert.ok(await evaluate('document.body.textContent.includes("QA Customer Online")'));
    });
    await check('EX-023','Pending booking does not add a second customer notice',['Open My notifications after new pending request'],'Only the existing confirmed booking notice remains',async()=>{
        await navigate('/my-notifications'); assert.equal(await evaluate('Array.from(document.querySelectorAll("h2,h3,strong")).filter(e=>e.textContent.trim().startsWith("Booking approved") && e.textContent.trim().endsWith("To Pay")).length'),1);
    });
    await check('EX-024','Customer profile form updates name and phone',['Open profile','Update name and phone','Save profile'],'Saved values are displayed',async()=>{
        await navigate('/my-profile'); await fill('#profile-name','QA Updated Customer'); await fill('#profile-phone','09173333333'); await submit('form[action$="/my-profile"]'); assert.ok(await evaluate('document.querySelector("#profile-name").value==="QA Updated Customer"'));
    });
    await check('EX-025','Customer notification Read button opens its reservation',['Open notification list','Click first read/open action'],'Booking detail is opened and notification marked read',async()=>{
        await navigate('/my-notifications'); const selector=await evaluate('document.querySelector("form[action*=\\"/my-notifications/\\"]")?.getAttribute("action")'); assert.ok(selector);
        const previous=loads; await click(`form[action="${selector}"] button`); await loaded(previous); assert.ok(await evaluate('location.pathname.startsWith("/bookings/")'));
    });
    await logout();
    await check('EX-026','Public category filter and reset navigation work',['Open homepage with Cottage category','Inspect matching cards'],'Cottage category stays selected',async()=>{
        await navigate('/?type=Cottage'); assert.equal(await evaluate('document.querySelector("[name=type]").value'),'Cottage'); assert.ok(await evaluate('document.body.textContent.includes("QA Cottage")'));
    });
    await check('EX-027','New user registration is accepted with valid fields',['Open sign-up','Fill unique username/email and matching passwords','Submit'],'Redirect to login with account-created message',async()=>{
        await navigate('/sign-up'); for(const[name,value]of Object.entries({name:'QA Registration',username:'qa_registered_browser',email:'qa-register-browser@example.test',password:'AuditRegistration123!',password_confirmation:'AuditRegistration123!'}))await fill(`[name="${name}"]`,value);
        await submit('form[action$="/sign-up"]'); assert.equal(await evaluate('location.pathname'),'/login'); assert.ok(await evaluate('document.body.textContent.includes("Account created successfully")'));
    });
    await check('EX-028','Forgot password submits to local mail sink',['Open forgot-password','Enter known QA email','Request reset link'],'No server error; local recovery message captured',async()=>{
        await navigate('/forgot-password'); await fill('[name=email]','qa-user@example.test'); await submit('form[action$="/forgot-password"]'); assert.equal(documentStatus,200);
        const messages=JSON.parse(await readFile(`${output}/smtp-capture.json`,'utf8')); assert.ok(messages.some(message=>/reset-password/i.test(message.body)));
    });
    await check('EX-029','Mobile public page fits viewport',['Resize to 390px','Open homepage'],'No page-level horizontal overflow',async()=>{
        await send('Emulation.setDeviceMetricsOverride',{width:390,height:844,deviceScaleFactor:1,mobile:true}); await navigate('/'); assert.ok(await evaluate('document.documentElement.scrollWidth<=innerWidth')); await capture('public-mobile');
    });
} finally {
    process.exitCode = results.some(result => result.status === 'FAIL') || consoleErrors.length > 0 ? 1 : 0;
    await writeFile(`${output}/browser-extra-results.json`, JSON.stringify({results,controls,consoleErrors},null,2));
    console.log(JSON.stringify({tests:results.length,passed:results.filter(r=>r.status==='PASS').length,failed:results.filter(r=>r.status==='FAIL').length,consoleErrors:consoleErrors.length}));
    await send('Page.close').catch(()=>{}); socket.close();
}
