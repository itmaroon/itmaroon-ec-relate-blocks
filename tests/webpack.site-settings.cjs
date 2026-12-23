const path=require('path');const base=require('../webpack.config');
module.exports={...base,entry:{'blocks/products-block/index':path.resolve(__dirname,'../src/blocks/products-block/index.tsx'),'blocks/cart-block/view':path.resolve(__dirname,'../src/blocks/cart-block/view.ts')},output:{...base.output,clean:false}};
