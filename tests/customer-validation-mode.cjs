const {test}=require('node:test');const assert=require('node:assert/strict');const fs=require('node:fs');const path=require('node:path');const ts=require('typescript');
test('typed admin mode preserves the legacy customer validation HTTP request',async()=>{
 const view=fs.readFileSync(path.join(__dirname,'../src/blocks/cart-block/view.ts'),'utf8');
 const ast=ts.createSourceFile('view.ts',view,ts.ScriptTarget.Latest,true);let mode;
 const walk=node=>{if(ts.isCallExpression(node)&&node.expression.getText(ast)==='sendRegistrationRequest'&&node.arguments[0]?.getText(ast)==='targetUrl')mode=node.arguments[2]?.text;ts.forEachChild(node,walk);};walk(ast);assert.equal(mode,'admin');
 const entry=require.resolve('itmar-block-packages/front');
 const source=fs.readFileSync(path.join(path.dirname(entry),'../esm/shopfiApi.js'),'utf8');
 const js=ts.transpileModule(source,{compilerOptions:{module:ts.ModuleKind.CommonJS,target:ts.ScriptTarget.ES2020}}).outputText;
 const calls=[],response={success:true,data:{authenticated:true,valid:true}};
 const fetch=async(url,options)=>{calls.push({url,method:options.method,credentials:options.credentials,headers:options.headers,body:options.body.toString()});return{ok:true,headers:{get:()=> 'application/json'},json:async()=>response};};
 const mod={exports:{}};new Function('require','module','exports','window','fetch',js)(()=>({__:v=>v}),mod,mod.exports,{},fetch);
 const data={action:'itmar_validate_customer',_wpnonce:'fixture-nonce'};
 const oldResult=await mod.exports.sendRegistrationRequest('https://fixture.test/wp-admin/admin-ajax.php',data,'ajax');
 const result=await mod.exports.sendRegistrationRequest('https://fixture.test/wp-admin/admin-ajax.php',data,mode);
 assert.deepEqual(calls[1],calls[0]);assert.deepEqual(result,oldResult);
 assert.equal(new URLSearchParams(calls[1].body).get('_wpnonce'),'fixture-nonce');assert.equal(calls[1].credentials,'same-origin');
});
