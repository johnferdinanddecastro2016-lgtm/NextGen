try {
    await send('Page.enable'); await send('Runtime.enable'); await send('Network.enable'); await send('Page.bringToFront');
    await send('Emulation.setDeviceMetricsOverride',{width:1440,height:1000,deviceScaleFactor:1,mobile:false});
    await login('owner');
    await check('RT-001','Resort settings save with complete contact details',['Open Resort settings','Fill required contact phone/email/address','Submit Save'],'Successful settings update without validation error',async()=>{
        await navigate('/settings/resort');
        for(const[name,value]of Object.entries({contact_phone:'09174444444',contact_email:'qa-resort@example.test',address:'QA Test Resort Manila'}))await fill(`[name="${name}"]`,value);
        assert.equal(await evaluate('document.querySelector("form[action$=\\"/settings/resort\\"]").checkValidity()'),true);
        await submit('form[action$="/settings/resort"]'); assert.equal(documentStatus,200); assert.ok(await evaluate('!document.querySelector(".flash-message.error")')); await capture('resort-settings-save-retest');
    });
    await check('RT-002','Cross-site write without CSRF proof is rejected',['Send unauthenticated POST with foreign Origin and no CSRF token'],'HTTP 419 and no new resource',async()=>{
        const response=await fetch(base+'/resources',{method:'POST',redirect:'manual',headers:{Origin:'https://attacker.example','Content-Type':'application/x-www-form-urlencoded'},body:'name=ShouldNotExist'});
        assert.equal(response.status,419);
    });
    await logout();
}finally{
    process.exitCode = results.some(result => result.status === 'FAIL') || consoleErrors.length > 0 ? 1 : 0;
    await writeFile(`${output}/browser-retest-results.json`,JSON.stringify({results,controls,consoleErrors},null,2));
    console.log(JSON.stringify({tests:results.length,passed:results.filter(r=>r.status==='PASS').length,failed:results.filter(r=>r.status==='FAIL').length}));
    await send('Page.close').catch(()=>{});socket.close();
}
