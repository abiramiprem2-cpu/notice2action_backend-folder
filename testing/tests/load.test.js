const path = require('path');
require('dotenv').config({ path: path.resolve(__dirname, '../.env') });
const { expect } = require('chai');
const autocannon = require('autocannon');

const BASE_URL = (process.env.API_BASE_URL || 'http://localhost/notice2action_backend').replace(/\/+$/, '');
const CONNECTIONS = Number(process.env.LOAD_CONNECTIONS || 5);
const DURATION = Number(process.env.LOAD_DURATION_SEC || 2);
const MAX_P97_MS = Number(process.env.MAX_P97_LATENCY_MS || 1500);

function runLoad(url) {
  return new Promise((resolve, reject) => {
    autocannon({ url, connections: CONNECTIONS, duration: DURATION }, (err, res) =>
      err ? reject(err) : resolve(res)
    );
  });
}

describe('Backend Load & Performance Suite', function () {
  this.timeout(60000);

  const targets = [
    ['LOAD-01', 'fetch_documents.php', '/documents/fetch_documents.php?user_id=1'],
    ['LOAD-02', 'analytics.php', '/documents/analytics.php?user_id=1'],
    ['LOAD-03', 'tasks/fetch_tasks.php', '/tasks/fetch_tasks.php?user_id=1'],
    ['LOAD-04', 'profile_fetch.php', '/profile/profile_fetch.php?user_id=1'],
  ];

  targets.forEach(([id, name, endpoint]) => {
    it(`${id}-ERR: ${name} handles ${CONNECTIONS} concurrent connections with 0 transport errors`, async () => {
      const res = await runLoad(`${BASE_URL}${endpoint}`);
      expect(res.errors).to.equal(0);
      expect(res.timeouts).to.equal(0);
    });

    it(`${id}-LAT: ${name} P97.5 latency < ${MAX_P97_MS}ms`, async () => {
      const res = await runLoad(`${BASE_URL}${endpoint}`);
      const p97 = res.latency.p97_5 ?? res.latency.p99 ?? res.latency.max;
      expect(p97).to.be.below(MAX_P97_MS);
    });

    it(`${id}-RPS: ${name} sustains > 5 req/sec`, async () => {
      const res = await runLoad(`${BASE_URL}${endpoint}`);
      expect(res.requests.average).to.be.above(5);
    });
  });
});
