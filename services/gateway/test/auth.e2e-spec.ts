import { INestApplication } from '@nestjs/common';
import { generateKeyPair, SignJWT, UnsecuredJWT } from 'jose';
import request from 'supertest';
import { ADMIN, login, makeApp, RECRUITER } from './helpers';

describe('Authentication (e2e)', () => {
  let app: INestApplication;

  beforeEach(async () => {
    ({ app } = await makeApp());
  });
  afterEach(() => app.close());

  const http = () => request(app.getHttpServer());

  describe('login', () => {
    it('returns an access token and sets the refresh token only as an HttpOnly cookie', async () => {
      const res = await http().post('/auth/login').send(ADMIN).expect(200);
      expect(res.body.accessToken).toMatch(/^ey/);
      expect(res.body.user).toMatchObject({ email: ADMIN.email, roles: ['ADMIN'] });
      expect(res.body.refreshToken).toBeUndefined();
      expect(res.body.user.passwordHash).toBeUndefined();
      const cookie = ([] as string[]).concat(res.headers['set-cookie']).join(';');
      expect(cookie).toMatch(/tp_refresh=/);
      expect(cookie).toMatch(/HttpOnly/i);
      expect(cookie).toMatch(/SameSite=Strict/i);
      expect(cookie).toMatch(/Path=\/auth/);
    });

    it('treats the e-mail case-insensitively and rejects malformed addresses', async () => {
      await http().post('/auth/login').send({ ...ADMIN, email: '  ADMIN@TalentPipe.test ' }).expect(400);
      await http().post('/auth/login').send({ ...ADMIN, email: 'ADMIN@TalentPipe.test' }).expect(200);
    });

    it('gives the same answer for an unknown e-mail and a wrong password (no user enumeration)', async () => {
      const unknown = await http().post('/auth/login').send({ email: 'nobody@talentpipe.test', password: 'x' });
      const wrong = await http().post('/auth/login').send({ email: ADMIN.email, password: 'wrong-password' });
      expect(unknown.status).toBe(401);
      expect(wrong.status).toBe(401);
      expect(unknown.body.message).toBe(wrong.body.message);
    });

    it('locks the account after repeated failures, even for the right password', async () => {
      for (let i = 0; i < 3; i++) {
        await http().post('/auth/login').send({ email: RECRUITER.email, password: 'bad-password' }).expect(401);
      }
      const res = await http().post('/auth/login').send(RECRUITER).expect(401);
      expect(res.body.message).toBe('Invalid credentials');
    });

    it('rejects malformed payloads and unexpected fields', async () => {
      await http().post('/auth/login').send({ email: 'not-an-email', password: 'x' }).expect(400);
      await http().post('/auth/login').send({ ...ADMIN, isAdmin: true }).expect(400);
    });

    it('rate-limits login attempts per client', async () => {
      const attempts = [];
      for (let i = 0; i < 6; i++) {
        attempts.push(await http().post('/auth/login').send({ email: 'x@talentpipe.test', password: 'x' }));
      }
      expect(attempts.slice(0, 5).every((r) => r.status === 401)).toBe(true);
      expect(attempts[5].status).toBe(429);
    });
  });

  describe('refresh token rotation', () => {
    it('issues a new pair and accepts the new refresh token', async () => {
      const { cookie } = await login(app, ADMIN);
      const first = await http().post('/auth/refresh').set('Cookie', cookie).set('X-TalentPipe-CSRF', '1').expect(200);
      const next = ([] as string[]).concat(first.headers['set-cookie'])[0].split(';')[0];
      expect(next).not.toBe(cookie);
      await http().post('/auth/refresh').set('Cookie', next).set('X-TalentPipe-CSRF', '1').expect(200);
    });

    it('detects reuse of a rotated token and revokes the whole session', async () => {
      const { cookie } = await login(app, ADMIN);
      const first = await http().post('/auth/refresh').set('Cookie', cookie).set('X-TalentPipe-CSRF', '1').expect(200);
      const legit = ([] as string[]).concat(first.headers['set-cookie'])[0].split(';')[0];

      // An attacker replays the old token...
      await http().post('/auth/refresh').set('Cookie', cookie).set('X-TalentPipe-CSRF', '1').expect(401);
      // ...so the legitimate (newer) token is revoked too.
      await http().post('/auth/refresh').set('Cookie', legit).set('X-TalentPipe-CSRF', '1').expect(401);
    });

    it('requires the anti-CSRF header', async () => {
      const { cookie } = await login(app, ADMIN);
      await http().post('/auth/refresh').set('Cookie', cookie).expect(403);
    });

    it('rejects a missing or forged refresh token', async () => {
      await http().post('/auth/refresh').set('X-TalentPipe-CSRF', '1').expect(401);
      await http().post('/auth/refresh').set('Cookie', 'tp_refresh=forged').set('X-TalentPipe-CSRF', '1').expect(401);
    });

    it('logout revokes the session', async () => {
      const { cookie } = await login(app, ADMIN);
      await http().post('/auth/logout').set('Cookie', cookie).set('X-TalentPipe-CSRF', '1').expect(204);
      await http().post('/auth/refresh').set('Cookie', cookie).set('X-TalentPipe-CSRF', '1').expect(401);
    });
  });

  describe('access tokens', () => {
    it('/auth/me returns the current user', async () => {
      const { accessToken } = await login(app, RECRUITER);
      const res = await http().get('/auth/me').set('Authorization', `Bearer ${accessToken}`).expect(200);
      expect(res.body).toMatchObject({ email: RECRUITER.email, roles: ['RECRUITER'] });
    });

    it('denies by default: no token, garbage token, tampered token', async () => {
      const { accessToken } = await login(app, RECRUITER);
      await http().get('/auth/me').expect(401);
      await http().get('/auth/me').set('Authorization', 'Bearer garbage').expect(401);
      const [h, p, s] = accessToken.split('.');
      const payload = JSON.parse(Buffer.from(p, 'base64url').toString());
      payload.roles = ['ADMIN'];
      const tampered = [h, Buffer.from(JSON.stringify(payload)).toString('base64url'), s].join('.');
      await http().get('/auth/users').set('Authorization', `Bearer ${tampered}`).expect(401);
    });

    it('rejects tokens signed with another key or with alg "none"', async () => {
      const { privateKey } = await generateKeyPair('RS256');
      const foreign = await new SignJWT({ email: ADMIN.email, roles: ['ADMIN'] })
        .setProtectedHeader({ alg: 'RS256' })
        .setSubject('x')
        .setIssuer('talentpipe-gateway')
        .setAudience('talentpipe')
        .setExpirationTime('5m')
        .sign(privateKey);
      await http().get('/auth/me').set('Authorization', `Bearer ${foreign}`).expect(401);

      const unsigned = new UnsecuredJWT({ roles: ['ADMIN'] })
        .setSubject('x')
        .setIssuer('talentpipe-gateway')
        .setAudience('talentpipe')
        .encode();
      await http().get('/auth/me').set('Authorization', `Bearer ${unsigned}`).expect(401);
    });
  });

  describe('user administration', () => {
    it('is reserved to administrators', async () => {
      const { accessToken } = await login(app, RECRUITER);
      await http().get('/auth/users').set('Authorization', `Bearer ${accessToken}`).expect(403);
    });

    it('lets an administrator create a user, with a strong password policy', async () => {
      const { accessToken } = await login(app, ADMIN);
      const auth = { Authorization: `Bearer ${accessToken}` };
      const base = { email: 'manager@talentpipe.test', fullName: 'Hugo Manager', roles: ['HIRING_MANAGER'] };

      await http().post('/auth/users').set(auth).send({ ...base, password: 'short' }).expect(400);
      await http().post('/auth/users').set(auth).send({ ...base, password: 'Password1234' }).expect(400);
      await http().post('/auth/users').set(auth).send({ ...base, password: 'long-enough-pass', roles: ['ROOT'] }).expect(400);
      await http().post('/auth/users').set(auth).send({ ...base, fullName: '<script>', password: 'long-enough-pass' }).expect(400);

      const created = await http().post('/auth/users').set(auth).send({ ...base, password: 'long-enough-pass' }).expect(201);
      expect(created.body).toMatchObject({ email: base.email, roles: ['HIRING_MANAGER'] });
      await http().post('/auth/users').set(auth).send({ ...base, password: 'long-enough-pass' }).expect(409);
      await login(app, { email: base.email, password: 'long-enough-pass' });
    });
  });
});
