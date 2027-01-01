import { test } from 'node:test';
import assert from 'node:assert/strict';
import { Visitor, emptyMailbox, field, mail, php } from 'wp-dry-run/site';

const address = { first_name: 'Anna', last_name: 'Example', address_1: 'Via Finta 1', city: 'Genova', state: 'GE', postcode: '16100', country: 'IT', phone: '0100000000' };
const email = () => `buyer${Math.random().toString(36).slice(2, 10)}@example.org`;
const product = await php("return get_option('test_product');");

/** Puts the product in the cart and opens the classic checkout. */
async function checkout(visitor) {
  await visitor.get(`/?add-to-cart=${product}`);
  return (await visitor.get('/classic-checkout/')).text;
}

async function placeOrder(visitor, page, extra = {}) {
  const billing = Object.fromEntries(Object.entries(address).map(([k, v]) => [`billing_${k}`, v]));
  const nonce = field(page, 'woocommerce-process-checkout-nonce');
  return JSON.parse((await visitor.post('/?wc-ajax=checkout', { ...billing, billing_email: email(), payment_method: 'cod', 'woocommerce-process-checkout-nonce': nonce, _wp_http_referer: '/classic-checkout/', ...extra })).text);
}

const password = 'test-password';
const userId = (login) => php(`$u = get_user_by('login', '${login}') ?: get_user_by('email', '${login}'); return $u ? $u->ID : 0;`);
const approval = async (id) => String(await php(`return get_user_meta(${id}, 'user_approval', true);`));

/** Who the REST API thinks this visitor is. */
async function whoAmI(visitor) {
  const nonce = (await visitor.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text;
  const r = await visitor.get('/wp-json/wp/v2/users/me', { 'x-wp-nonce': nonce });
  return r.status === 200 ? JSON.parse(r.text).id : 0;
}

async function saveProfile(admin, id, approved) {
  const page = (await admin.get(`/wp-admin/user-edit.php?user_id=${id}`)).text;
  const fields = { _wpnonce: field(page, '_wpnonce'), action: 'update', user_id: id, checkuser_id: 1, email: field(page, 'email'), nickname: field(page, 'nickname'), role: 'customer', user_approval_shown: 1 };
  return admin.post(`/wp-admin/user-edit.php?user_id=${id}`, approved ? { ...fields, user_approval: 1 } : fields);
}

test('a customer who is waiting cannot sign in, and reads why', async () => {
  const visitor = new Visitor();
  assert.equal(await visitor.login('waiting', password), false);
  const page = await visitor.post('/wp-login.php', { log: 'waiting', pwd: password });
  assert.match(page.text, /awaiting approval/);
  const wrong = await visitor.post('/wp-login.php', { log: 'waiting', pwd: 'guess' });
  assert.doesNotMatch(wrong.text, /awaiting approval/, 'who does not know the password learns nothing');
});

test('approved customers and shop managers come in', async () => {
  for (const login of ['approved', 'manager']) {
    const visitor = new Visitor();
    assert.ok(await visitor.login(login, password), login);
    await visitor.get('/'); // Version 1 signed people out while they browsed.
    assert.equal(await whoAmI(visitor), await userId(login));
  }
});

test('from registration to approval, and back', async () => {
  emptyMailbox();
  const visitor = new Visitor();
  const address = email();
  const page = (await visitor.get('/my-account/')).text;
  const answer = await visitor.post('/my-account/', { email: address, password, 'woocommerce-register-nonce': field(page, 'woocommerce-register-nonce'), _wp_http_referer: '/my-account/', register: 'Register' });
  const id = await userId(address);
  assert.ok(id, 'the account exists');
  assert.equal(await whoAmI(visitor), 0, 'but does not open');
  assert.ok(answer.text.includes('Your account is awaiting approval'), 'the page says why');
  assert.equal(mail().filter((m) => m.to === 'admin@example.org').length, 1, 'one email to the shop');
  assert.ok(mail().some((m) => m.to === address && /awaiting approval/.test(m.message)));

  emptyMailbox();
  const admin = new Visitor();
  await admin.login();
  await saveProfile(admin, id, true);
  await saveProfile(admin, id, true);
  assert.equal(await approval(id), '1');
  assert.deepEqual(mail().filter((m) => m.to === address).map((m) => m.subject), ['Your account has been approved'], 'one email, even when saved twice');
  assert.ok(await visitor.login(address, password));
  assert.equal(await whoAmI(visitor), id);

  await saveProfile(admin, id, false);
  assert.equal(await whoAmI(visitor), 0, 'the open session ends');
});

test('an account opened at checkout does not skip the approval', async () => {
  const visitor = new Visitor();
  const address = email();
  await placeOrder(visitor, await checkout(visitor), { billing_email: address, createaccount: 1, account_password: password });
  assert.equal(await userId(address), 0);
  assert.equal(await whoAmI(visitor), 0);
});

test('bulk approval: only with the nonce, only for customers', async () => {
  const id = await userId('waiting');
  const admin = new Visitor();
  await admin.login();
  const nonce = field((await admin.get('/wp-admin/users.php')).text, '_wpnonce');
  const action = `/wp-admin/users.php?action=approve_customers&users[]=${id}&users[]=1`;
  await admin.get(action);
  assert.equal(await approval(id), '');
  await admin.get(`${action}&_wpnonce=${nonce}`);
  assert.equal(await approval(id), '1');
  assert.equal(await approval(1), '', 'the administrator is not a customer');
  await php(`delete_user_meta(${id}, 'user_approval'); return true;`);
});
