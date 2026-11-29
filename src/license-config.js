// SAFE RELEASE SWITCH. Leave OFF on the existing Ali production site.
// After a licensed host, D1, secrets, and Ali's gift entitlement are verified:
// 1. Deploy with mode 'observe'; copy Ali's installation ID into the admin panel.
// 2. Issue Ali a permanent gift license and test on his phone.
// 3. Only then set mode 'enforce' on a separately hosted commercial site.
export const LICENSE_CONFIG = Object.freeze({
  mode: 'off',                    // off | observe | enforce
  apiBase: '',                   // e.g. https://anbar-license.<account>.workers.dev
  publicJwk: null,              // ECDSA P-256 PUBLIC key only; never commit private JWK
  contactUrl: 'https://parvizbahramib73.github.io/personal-brand-website/'
});
