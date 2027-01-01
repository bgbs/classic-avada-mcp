'use strict';

// Real Web Crypto, with an injectable ciphertext repository and clock.
// Strict IndexedDB transactions and UI integration require a real browser.
const assert = require('node:assert/strict');
const {vault, generate, ttl} = require('../../lab/licensed/recovery.js');

async function exercise() {
  let now = Date.now();
  const records = new Map();
  const config = {scope:generate(),generation:generate(),mode:'backend',version:3};
  const storage = async ({scope,id,previous,next}) => {
    if (!id) {
      for (const [key,row] of records) if (row.scope === scope && row.expires <= now) records.delete(key);
      return structuredClone([...records.values()].filter(row => row.scope === scope));
    }
    const key = scope + id;
    if (records.get(key)?.revision !== previous) throw Error('Changed record.');
    if (next) records.set(key,structuredClone(next));
    else records.delete(key);
  };
  const connect = (options = {}, io = storage) => vault({...config,...options},io,() => now);
  const first = connect();
  const key = generate();
  const session = await first.start(key);
  const otherKey = generate();
  const other = await connect().start(otherKey);
  assert.notEqual(session.id,other.id);
  assert.equal(records.size,0);
  const baseline = {content:'Original fixture'};
  const current = {content:'Local edit ☕', pageOptions:{layout:'wide'}, inline:['Other work']};
  const submitted = {content:'Submitted text', pageOptions:{layout:'boxed'}};
  const work = {current,baseline,unresolvedOutcome:true,submittedWithoutVerifiedOutcome:submitted};
  const privateField = generate();
  const copy = structuredClone(work);
  copy.current.token = copy.current._wpnonce = copy.current.api_key = privateField;
  const waiting = session.save(copy);
  copy.current.content = 'Later edit';
  await waiting;
  const [row] = await first.list();
  assert.equal(row.revision,1);
  assert.equal(row.expires,now + ttl);
  assert.deepEqual(Object.keys(row).sort(),['body','created','expires','id','iv','revision','scope']);
  for (const secret of [current.content,submitted.content,baseline.content,key,privateField,config.generation]) {
    assert.equal(Buffer.from(row.body).includes(secret),false);
  }
  const reopened = connect({mode:'live'});
  const reviewed = await reopened.unlock(row,key);
  assert.equal(reviewed.staleGeneration,false);
  assert.equal(reviewed.staleVersion,false);
  assert.equal(reviewed.mode,'backend');
  assert.deepEqual(reviewed.work,work);
  assert.equal(JSON.stringify(reviewed).includes(privateField),false);
  assert.equal(JSON.stringify(reviewed).includes(key),false);
  const stale = await connect({generation:generate(),version:4}).unlock(row,key);
  assert.equal(stale.staleGeneration,true);
  assert.equal(stale.staleVersion,true);
  assert.equal(stale.work.unresolvedOutcome,true);
  assert.equal(stale.apply,undefined);
  assert.equal(stale.submit,undefined);
  await assert.rejects(reopened.unlock(row,otherKey));
  await assert.rejects(reopened.unlock(row,'short'));
  const foreign = generate();
  assert.deepEqual(await connect({scope:foreign}).list(),[]);
  await assert.rejects(connect({scope:foreign}).unlock(row,key));
  await assert.rejects(connect({scope:foreign}).unlock({...row,scope:foreign},key));
  for (const field of ['body','iv']) {
    const altered = structuredClone(row);
    if (field === 'body') new Uint8Array(altered.body)[1] ^= 1;
    else altered.iv[0] ^= 1;
    await assert.rejects(reopened.unlock(altered,key));
  }
  await assert.rejects(reopened.unlock({...row,id:other.id},key));
  await assert.rejects(reopened.unlock({...row,revision:2},key));
  await assert.rejects(reopened.unlock({...row,created:now-1000,expires:row.expires-1000},key));

  // Reverting the form to the old baseline cannot resolve an interrupted save.
  const undo = {...work,current:baseline};
  const oversized = {...work,current:{content:'é'.repeat(65536)+'!'}};
  await Promise.all([session.save(undo),session.save(oversized),other.save(undo)]);
  const latest = (await reopened.list()).find(r => r.id === session.id);
  assert.equal(latest.revision,3);
  assert.notDeepEqual(latest.iv,row.iv);
  assert.equal(records.size,2);
  const large = (await reopened.unlock(latest,key)).work;
  assert.equal(Buffer.byteLength(large.current.content),131073);
  assert.deepEqual(large,oversized);
  await assert.rejects(reviewed.discard());
  assert.equal(records.size,2);
  const second = (await reopened.list()).find(r => r.id === other.id);
  const separate = await reopened.unlock(second,otherKey);
  assert.deepEqual(separate.work,undo);
  await separate.discard();
  await assert.rejects(other.save(work));
  assert.equal(records.size,1);

  // A checkpoint must await storage completion. A failed write poisons
  // this journal and cannot be silently retried by the next queued task.
  let writes = 0, started, reject;
  const entered = new Promise(resolve => { started = resolve; });
  const failing = await connect({},() => new Promise((_,rejectWrite) => {
    ++writes;
    reject = rejectWrite;
    started();
  })).start(generate());
  const result = failing.save(work);
  const queued = failing.save(undo);
  await entered;
  assert.equal(writes,1);
  reject(Error('Storage exhausted.'));
  await Promise.all([assert.rejects(result),assert.rejects(queued)]);
  assert.equal(writes,1);
  now += ttl;
  await assert.rejects(first.unlock(latest,key));
  await assert.rejects(session.save(work));
  assert.deepEqual(await first.list(),[]);
  assert.equal(records.size,0);
}

exercise().then(() => console.log('Encrypted recovery contracts passed.')).catch(() => {
  // Do not print test data or keys on assertion failures.
  console.error('Encrypted recovery contract failed.');
  process.exitCode = 1;
});
