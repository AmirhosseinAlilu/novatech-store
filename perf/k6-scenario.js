import http from 'k6/http';
import { check, group, sleep } from 'k6';

export const options = {
  stages: [
    { duration: '30s', target: 10 }, // Ramp up to 10 users
    { duration: '1m', target: 20 },  // Steady state at 20 users
    { duration: '15s', target: 0 },  // Ramp down
  ],
  thresholds: {
    'http_req_duration{group:::Cached Public GETs}': ['p(95)<300'],
    'http_req_duration{group:::Filtered Listing & Search}': ['p(95)<600'],
    'http_req_duration{group:::Checkout Summary}': ['p(95)<800'],
    'http_req_failed': ['rate<0.01'],
  },
};

const BASE_URL = __ENV.BASE_URL || 'http://127.0.0.1:8000';

export default function () {
  const rand = Math.random();

  if (rand < 0.50) {
    // 50% Cached Public GETs
    group('Cached Public GETs', function () {
      const endpoints = ['/api/v1/health', '/api/v1/categories', '/api/v1/products'];
      const ep = endpoints[Math.floor(Math.random() * endpoints.length)];
      const res = http.get(`${BASE_URL}${ep}`, {
        headers: { Accept: 'application/json' },
      });
      check(res, {
        'status is 200 or 304': (r) => r.status === 200 || r.status === 304,
      });
    });
  } else if (rand < 0.70) {
    // 20% Filtered Listing & Search
    group('Filtered Listing & Search', function () {
      const endpoints = [
        '/api/v1/products?sort=newest&page=1',
        '/api/v1/search/suggestions?q=samsung',
      ];
      const ep = endpoints[Math.floor(Math.random() * endpoints.length)];
      const res = http.get(`${BASE_URL}${ep}`, {
        headers: { Accept: 'application/json' },
      });
      check(res, {
        'status is 200': (r) => r.status === 200,
      });
    });
  } else if (rand < 0.85) {
    // 15% Authenticated Cart
    group('Auth Cart', function () {
      const res = http.get(`${BASE_URL}/api/v1/cart`, {
        headers: { Accept: 'application/json' },
      });
      check(res, {
        'status is 200 or 401': (r) => r.status === 200 || r.status === 401,
      });
    });
  } else if (rand < 0.95) {
    // 10% Checkout Summary
    group('Checkout Summary', function () {
      const res = http.post(`${BASE_URL}/api/v1/checkout/summary`, JSON.stringify({}), {
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
      });
      check(res, {
        'status is 200 or 422': (r) => r.status === 200 || r.status === 422,
      });
    });
  } else {
    // 5% Blog
    group('Blog', function () {
      const res = http.get(`${BASE_URL}/api/v1/blog/posts`, {
        headers: { Accept: 'application/json' },
      });
      check(res, {
        'status is 200': (r) => r.status === 200,
      });
    });
  }

  sleep(0.5);
}
