import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from 'playwright';

const root = process.env.WT_TEST_ROOT;
assert.ok(root && root.startsWith(process.env.RUNNER_TEMP + '/'));
const base = 'http://127.0.0.1:8793/webtrees';
const index = base + '/index.php';
const route = name => index + '?' + new URLSearchParams({route:'/webtrees'+name});
const individual = (xref,slug) => route('/tree/source-fixture/individual/'+xref+'/'+slug);
const moduleName = '_potts_source_finder_';
const cli = (...args) => execFileSync('php',[path.join(root,'index.php'),...args],{cwd:root,stdio:'inherit'});
const sql = (script,...args) => execFileSync('python3',['-c',script,path.join(root,'data/source_fixture.sqlite'),...args],{encoding:'utf8'});
const gedcom = `0 HEAD
1 SOUR SourceFinderFixture
1 GEDC
2 VERS 5.5.1
2 FORM LINEAGE-LINKED
1 CHAR UTF-8
0 @I1@ INDI
1 NAME PrivateNameToken /PrivateSurnameToken/
2 RESN privacy
1 NAME Visible /Example/
1 BIRT
2 DATE 1 JAN 1850
2 PLAC Ballarat, Victoria, Australia
1 RESI
2 DATE 1 JAN 1880
2 PLAC PrivatePlaceToken, Victoria, Australia
2 RESN privacy
1 OCCU Research assistant
2 DATE 1 JAN 1882
2 PLAC ConfidentialPlaceToken, Victoria, Australia
2 RESN confidential
1 DEAT Y
0 @I2@ INDI
1 NAME LivingToken /RestrictedExample/
1 BIRT
2 DATE 1 JAN 2000
2 PLAC HiddenLivingPlaceToken
1 RESN privacy
0 @I3@ INDI
1 NAME ConfidentialRecordToken /Example/
1 BIRT
2 DATE 1 JAN 1852
1 RESN confidential
0 TRLR
`;
const browser = await chromium.launch({headless:true});
const makeContext = async () => {
  const context = await browser.newContext();
  // No requests to external search sites (even in this synthetic test).
  await context.route('**/*', route => route.request().url().startsWith(base)
    ? route.continue() : route.abort());
  return context;
};
const admin = await makeContext();
let guest;
const roleContexts=[];
const page = await admin.newPage();
async function visit(p,url) {
  const response = await p.goto(url,{waitUntil:'domcontentloaded'});
  return response;
}
async function searchContent(p) {
  const section = p.locator('.psf-wrap');
  await section.waitFor({state:'attached',timeout:20000});
  const data = await section.evaluate(el => ({
    text: el.textContent,
    urls: Array.from(el.querySelectorAll('a[href]'), a => ({href:a.href, rel:a.rel})),
  }));
  assert.ok(data.urls.length > 0,'Expected research links');
  assert.ok(data.urls.every(a => a.href.startsWith('https://') && a.rel.includes('noreferrer')),'Links must use HTTPS and suppress referrer');
  return data.text+' '+data.urls.map(a=>decodeURIComponent(a.href)).join(' ');
}
try {
  const setup = await admin.request.post(index,{form:{
    step:'6',lang:'en-US',dbtype:'sqlite',dbname:'source_fixture',tblpfx:'wt_',
    baseurl:base,wtname:'Source Fixture Admin',wtuser:'source-fixture-admin',
    wtpass:'fixture-only-password-29',wtemail:'admin@example.invalid'
  },maxRedirects:0});
  assert.equal(setup.status(),302,(await setup.text()).slice(0,1500));
  assert.ok(fs.existsSync(path.join(root,'data/config.ini.php')));
  cli('tree','source-fixture','--create','--title=Source Finder Synthetic Fixture');
  sql(String.raw`
import sqlite3,sys
with sqlite3.connect(sys.argv[1]) as db:
    rows=db.execute("SELECT gedcom_id FROM wt_gedcom WHERE gedcom_name='source-fixture'").fetchall()
    assert len(rows)==1
    ident=rows[0][0]
    db.execute("UPDATE wt_gedcom SET private=0,imported=1 WHERE gedcom_id=?",(ident,))
    db.execute("INSERT INTO wt_module (module_name,status) VALUES (?,?) ON CONFLICT(module_name) DO UPDATE SET status=excluded.status",(sys.argv[2],'enabled'))
    db.execute("INSERT INTO wt_module_privacy (gedcom_id,interface,module_name,access_level) VALUES (?,?,?,?)",(ident,r'Fisharebest\Webtrees\Module\ModuleTabInterface',sys.argv[2],2))
    for name,value in [('SHOW_LIVING_NAMES','0'),('SHOW_PRIVATE_RELATIONSHIPS','0')]:
        db.execute("INSERT INTO wt_gedcom_setting (gedcom_id,setting_name,setting_value) VALUES (?,?,?) ON CONFLICT(gedcom_id,setting_name) DO UPDATE SET setting_value=excluded.setting_value",(ident,name,value))
`,moduleName);
  // A privacy restriction permits signed-in members; confidential facts
  // and records remain restricted to the administrator/manager level.
  const rolePassword='source-fixture-role-password-29';
  const roleHash=execFileSync('php',['-r','echo password_hash($argv[1], PASSWORD_DEFAULT);',rolePassword],{encoding:'utf8'});
  sql(String.raw`
import sqlite3,sys
with sqlite3.connect(sys.argv[1]) as db:
    tree=db.execute("SELECT gedcom_id FROM wt_gedcom WHERE gedcom_name='source-fixture'").fetchone()[0]
    for name,role in [('source-fixture-member','access'),('source-fixture-editor','edit')]:
        db.execute("INSERT INTO wt_user (user_name,real_name,email,password) VALUES (?,?,?,?)",(name,name,name+'@example.invalid',sys.argv[2]))
        user=db.execute("SELECT user_id FROM wt_user WHERE user_name=?",(name,)).fetchone()[0]
        for pref in ['verified','verified_by_admin']:
            db.execute("INSERT INTO wt_user_setting (user_id,setting_name,setting_value) VALUES (?,?,?)",(user,pref,'1'))
        db.execute("INSERT INTO wt_user_gedcom_setting (user_id,gedcom_id,setting_name,setting_value) VALUES (?,?,?,?)",(user,tree,'canedit',role))
`,roleHash);
  const fixture=path.join(process.env.RUNNER_TEMP,'source-finder-fixture.ged');
  fs.writeFileSync(fixture,gedcom);
  cli('tree-import','source-fixture',fixture);
  guest=await makeContext();
  const gp=await guest.newPage();
  assert.ok((await visit(gp,individual('I1','Visible-Example')))?.ok(),'Guest could not visit deceased public record');
  const publicSearch=await searchContent(gp);
  assert.match(publicSearch,/Visible/);
  assert.match(publicSearch,/Ballarat/);
  assert.match(publicSearch,/Trove/i);
  for (const token of ['PrivateNameToken','PrivateSurnameToken','PrivatePlaceToken','LivingToken','HiddenLivingPlaceToken','ConfidentialPlaceToken','ConfidentialRecordToken']) {
    assert.ok(!publicSearch.includes(token),'Guest disclosure: '+token);
  }
  await visit(gp,individual('I2','LivingToken-RestrictedExample'));
  assert.equal(await gp.locator('.psf-wrap').count(),0,'Private living record exposed a research tab');

  for(const username of ['source-fixture-member','source-fixture-editor']){
    const context=await makeContext();
    roleContexts.push(context);
    const rp=await context.newPage();
    await visit(rp,route('/login'));
    await rp.locator('input[name=username]').fill(username);
    await rp.locator('input[name=password]').fill(rolePassword);
    await rp.locator('form').filter({has:rp.locator('input[name=password]')}).locator('button[type=submit]').first().click();
    await rp.locator('input[name=password]').waitFor({state:'detached'});
    assert.ok((await visit(rp,individual('I1','Visible-Example')))?.ok());
    const roleSearch=await searchContent(rp);
    assert.match(roleSearch,/PrivatePlaceToken/,'Member/editor may research an authorised private fact');
    assert.ok(!roleSearch.includes('ConfidentialPlaceToken'),'Confidential fact disclosed to '+username);
    await visit(rp,individual('I3','ConfidentialRecordToken-Example'));
    assert.equal(await rp.locator('.psf-wrap').count(),0,'Confidential record exposed to '+username);
  }

  await visit(page,route('/login'));
  if (await page.locator('input[name=password]').count()) {
    await page.locator('input[name=username]').fill('source-fixture-admin');
    await page.locator('input[name=password]').fill('fixture-only-password-29');
    await page.locator('form').filter({has:page.locator('input[name=password]')}).locator('button[type=submit]').first().click();
  }
  assert.ok((await visit(page,individual('I1','Visible-Example')))?.ok());
  const adminSearch=await searchContent(page);
  assert.match(adminSearch,/PrivatePlaceToken/,'Authorised administrator could not research restricted fact');
  assert.match(adminSearch,/ConfidentialPlaceToken/,'Authorised administrator could not research confidential fact');
  assert.ok((await visit(page,individual('I2','LivingToken-RestrictedExample')))?.ok());
  const privateSearch=await searchContent(page);
  assert.match(privateSearch,/LivingToken/,'Authorised administrator could not research private record');
  assert.ok((await visit(page,individual('I3','ConfidentialRecordToken-Example')))?.ok());
  assert.match(await searchContent(page),/ConfidentialRecordToken/,'Authorised administrator could not research confidential record');
  console.log('PASS real webtrees guest, member, editor and administrator record/fact privacy, visible birthplace, URL encoding and referrer protection');
} finally {
  for(const context of roleContexts) await context.close();
  await guest?.close();
  await admin.close();
  await browser.close();
}
