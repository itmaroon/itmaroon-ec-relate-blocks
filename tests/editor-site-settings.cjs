const {test}=require('node:test');const assert=require('node:assert/strict');const fs=require('node:fs');const path=require('node:path');const ts=require('typescript');
test('opening a legacy product block only reads site configuration and never saves connection attributes',async()=>{
 const effects=[],requests=[],changes=[],states=[];global.itmar_option={home_url:'https://fixture.test/'};
 const element={useMemo:f=>f(),useRef:v=>({current:v}),useEffect:f=>effects.push(f),useState:v=>[typeof v==='function'?v():v,next=>states.push(next)]};
 const req=n=>{
  if(n==='@wordpress/i18n')return{__:s=>s};if(n==='@wordpress/element')return element;
  if(n==='@wordpress/data')return{useSelect:f=>f(()=>({getBlocks:()=>[],getBlockParents:()=>[],getBlock:()=>null})),useDispatch:()=>({replaceInnerBlocks(){throw Error('Unexpected layout replacement');}})};
  if(n==='@wordpress/block-editor')return{useBlockProps:()=>({}),useInnerBlocksProps:p=>p};
  if(n==='itmar-block-packages')return{serializeBlockTree:v=>v,createBlockTree:v=>v,useRebuildChangeField:()=>{}};
  if(n==='react/jsx-runtime')return{jsx:()=>null,jsxs:()=>null,Fragment:()=>null};
  if(n==='@wordpress/api-fetch')return options=>{requests.push(options);return Promise.resolve(options.path.endsWith('site-config')?{productPost:'goods',shop_domain:'current.myshopify.com',configured:true,mode:'live'}:[]);};
  if(n==='@wordpress/components'||n.endsWith('.scss')||n.includes('ShopifyFieldSelector'))return{};throw Error(n);
 };
 const src=fs.readFileSync(path.join(__dirname,'../src/blocks/products-block/edit.tsx'),'utf8');
 const js=ts.transpileModule(src,{compilerOptions:{module:ts.ModuleKind.CommonJS,jsx:ts.JsxEmit.ReactJSX,target:ts.ScriptTarget.ES2020,esModuleInterop:true}}).outputText;
 const mod={exports:{}};new Function('require','module','exports',js)(req,mod,mod.exports);
 mod.exports.default({clientId:'fixture',attributes:{productPost:'obsolete',storeUrl:'obsolete.myshopify.com',shopId:'obsolete',headlessId:'obsolete',blocksAttributesArray:[],selectedFields:[],categoryArray:[],numberOfItems:3},setAttributes:a=>changes.push(a)});
 effects.forEach(f=>f());await new Promise(setImmediate);
 assert.ok(requests.some(r=>r.path.endsWith('/site-config')));assert.ok(requests.every(r=>!r.method||r.method==='GET'));
 assert.ok(!requests.some(r=>r.path.endsWith('/settings/save')));
 assert.ok(states.some(s=>s?.productPost==='goods'&&s?.shop_domain==='current.myshopify.com'));
 assert.ok(changes.every(a=>!['productPost','storeUrl','shopId','headlessId','apiSecretMask','adminTokenMask','storefrontTokenMask'].some(k=>k in a)));
});
