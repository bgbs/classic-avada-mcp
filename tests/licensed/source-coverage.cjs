'use strict';
const assert = require('node:assert/strict');
const check = require('../../lab/licensed/source-coverage.js');
const text = value => value.trim();
const source = (a,b) => '[fusion_title size="2"]'+a+'[/fusion_title][fusion_text]'+b+'[/fusion_text]';
const form = (a,b) => ({
  model:['fusion_title','fusion_text'].map((element,id) => ({
    id,element,parent:1,params:{element_content:id ? b : a}
  })),
  inline:[a,b]
});
const initial = form('A','B');
const one = form('new','B');
const valid = (work, a='new', b='B') => check(source('A','B'),source(a,b),initial,work,text);
assert.equal(valid(initial,'A'),true);
assert.equal(valid(one),true);
assert.equal(valid(one,'other'),false);
assert.equal(valid({...one,inline:['new','pending']}),false);
assert.equal(valid({...one,inline:['not submitted','B']}),false);
assert.equal(valid({...one,model:form('new','pending').model}),false);
assert.equal(valid(form('new','newer'),'new','newer'),false);
assert.equal(valid({...one,inline:[]}),false);
assert.equal(valid({...one,model:one.model.slice(1)}),false);
assert.equal(valid({...one,model:[...one.model].reverse()}),false);
const defaults = form('A','B');
defaults.model[1].params.admin_label = '';
assert.equal(check(source('A','B'),source('new','B'),defaults,one,text),true);
defaults.model[1].params.admin_label = 'not empty';
assert.equal(check(source('A','B'),source('new','B'),defaults,one,text),false);
const repeat=form('A','A');
assert.equal(check(source('A','A'),source('new','A'),repeat,form('new','A'),text),false);
console.log('Per-element submission coverage checks passed.');
