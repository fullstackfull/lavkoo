const { launch, visitor } = require('./lib'); const S = require('./shopper');
(async()=>{const b=await launch();const p=await visitor(b);await S.signInOnTheSite(p,'KW');
for (const a of ['/wallet','/loyalty']){await p.goto(S.shopOf('KW')+a);await S.ready(p);
await p.screenshot({path:'/tmp/claude-0/s/080616501035/scratchpad/acc'+a.slice(1)+'.png'});
console.log(p.url(), await p.locator('form').evaluateAll(f=>f.map(x=>x.action)), await p.locator('#filterCloseBtn').count(), await p.locator('.toast').allInnerTexts());}
await b.close()})()
