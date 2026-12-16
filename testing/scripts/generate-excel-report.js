const fs = require('fs');
const path = require('path');
const ExcelJS = require('exceljs');

async function generate() {
  const jsonPath = path.resolve(__dirname, '../reports/json/results.json');
  const outPath = path.resolve(__dirname, '../reports/excel/Backend_Vulnerability_Load_Report.xlsx');
  fs.mkdirSync(path.dirname(outPath), { recursive: true });

  const report = JSON.parse(fs.readFileSync(jsonPath, 'utf8'));
  const stats = report.stats || {};
  const wb = new ExcelJS.Workbook();

  const summary = wb.addWorksheet('Summary');
  summary.columns = [
    { header: 'Metric', key: 'metric', width: 28 },
    { header: 'Value', key: 'value', width: 22 },
  ];
  summary.addRows([
    { metric: 'Total Tests', value: stats.tests ?? 0 },
    { metric: 'Passed', value: stats.passes ?? 0 },
    { metric: 'Failed', value: stats.failures ?? 0 },
    { metric: 'Pass Rate (%)', value: stats.tests ? Number(((stats.passes / stats.tests) * 100).toFixed(2)) : 0 },
    { metric: 'Duration (ms)', value: stats.duration ?? 0 },
  ]);

  const cases = wb.addWorksheet('Test Cases');
  cases.columns = [
    { header: 'Suite', key: 'suite', width: 35 },
    { header: 'Test Title', key: 'title', width: 65 },
    { header: 'Status', key: 'status', width: 12 },
    { header: 'Duration (ms)', key: 'duration', width: 14 },
    { header: 'Error', key: 'err', width: 50 },
  ];

  function walk(suite, parent = '') {
    const title = suite.title ? (parent ? `${parent} > ${suite.title}` : suite.title) : parent;
    (suite.tests || []).forEach((t) => {
      cases.addRow({
        suite: title || 'Root',
        title: t.title,
        status: t.pending ? 'SKIPPED' : t.pass ? 'PASSED' : 'FAILED',
        duration: t.duration ?? 0,
        err: t.err?.message || '',
      });
    });
    (suite.suites || []).forEach((c) => walk(c, title));
  }
  (report.results || []).forEach((r) => walk(r));

  await wb.xlsx.writeFile(outPath);
  console.log('Backend Excel report generated:', outPath);
}

generate().catch((e) => {
  console.error(e);
  process.exit(1);
});
