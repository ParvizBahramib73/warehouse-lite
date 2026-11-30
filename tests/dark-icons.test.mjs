import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
const root=new URL('../',import.meta.url);
const read=(path)=>readFileSync(new URL(path,root),'utf8');
const app=read('src/app.js'),css=read('app.css'),sw=read('sw.js');

const contrast=(fg,bg)=>{
  const luminance=hex=>{
    const rgb=hex.match(/[a-f\d]{2}/gi).map(x=>parseInt(x,16)/255);
    const vals=rgb.map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);
    return .2126*vals[0]+.7152*vals[1]+.0722*vals[2];
  };
  const [dark,light]=[luminance(fg),luminance(bg)].sort((x,y)=>x-y);
  return (light+.05)/(dark+.05);
};

test('dashboard and navigation replace font-dependent symbols with inlined SVG',()=>{
  for(const symbol of ['⌂','▦','↓','↑','♙','◷','▤','⚙','◈','↗','▣','□'])
    assert.ok(app.includes(`'${symbol}':`),`missing icon ${symbol}`);
  assert.match(app,/const uiIcon=symbol=>ICON_PATHS\[symbol\]/);
  assert.match(app,/class="ui-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"/);
  assert.match(app,/class="nav-icon" aria-hidden="true">\$\{uiIcon\(icon\)\}/);
  assert.match(app,/class="mob-icon" aria-hidden="true">\$\{uiIcon\(icon\)\}/);
  assert.match(app,/class="stat-icon green">\$\{uiIcon\(icon\)\}/);
  assert.doesNotMatch(app,/class="stat-icon green">\$\{icon\}/);
});

test('night theme and automatic OS night theme both give icons explicit colors',()=>{
  assert.match(css,/:root\[data-theme=dark\] \.stat-icon\.green\{background:#244b46;color:#b7f4d6\}/);
  assert.match(css,/:root\[data-theme=auto\] \.stat-icon\.green\{background:#244b46;color:#b7f4d6\}/);
  assert.match(css,/:root\[data-theme=dark\] \.mob\.active\{color:#80e9c6\}/);
  assert.match(css,/:root\[data-theme=auto\] \.mob\.active\{color:#80e9c6\}/);
  assert.match(css,/\.ui-icon\{[^}]*stroke:currentColor/);
  assert.ok(contrast('#b7f4d6','#244b46')>=7,'night card icon must have strong contrast');
  assert.ok(contrast('#116b52','#def3e8')>=4.5,'light card icon must remain readable');
  assert.ok(contrast('#c0d2da','#172c35')>=4.5,'night inactive nav should be visible');
  assert.ok(contrast('#80e9c6','#172c35')>=4.5,'night active nav should be visible');
});

test('responsive UI update preserves IndexedDB and refreshes the offline PWA shell',()=>{
  assert.match(sw,/v029-\d{8}[a-z]/);
  assert.match(read('src/data.js'),/DB_NAME='warehouse-lite-v02-irr'/);
  assert.match(read('package.json'),/"version": "0.2.9"/);
  assert.match(app,/نسخه ۰\.۲\.۹/);
});


test('empty-state illustration replaces the raw square placeholder',()=>{
  assert.match(app,/const EMPTY_STATE_ICON = `<svg class=\"empty-illustration\"/);
  assert.doesNotMatch(app,/empty-icon\">□</);
  assert.match(css,/\.empty \.empty-illustration\{[^}]*stroke:currentColor/);
});
