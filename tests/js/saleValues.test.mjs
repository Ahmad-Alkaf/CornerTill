import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import ts from "typescript";

// The file has only type imports, so its JavaScript runs alone.
const source = readFileSync(
  new URL("../../resources/js/Utilities/saleValues.ts", import.meta.url),
  "utf8",
);
const { outputText } = ts.transpileModule(source, {
  compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2020 },
});
const { saleLineAmounts, saleTotals } = await import(
  "data:text/javascript," + encodeURIComponent(outputText)
);

const line = (price, quantity = 1) => ({ price, quantity });
const inCents = (n) => Math.round(n * 100);

/** Each line adds up, and each column adds up to the summary of the receipt. */
function assertAddsUp(lines, taxPercent) {
  const amounts = saleLineAmounts(lines, taxPercent).filter((a) => a !== null);
  const totals = saleTotals(lines, taxPercent);
  const where = JSON.stringify({ lines, taxPercent });
  for (const a of amounts)
    assert.equal(inCents(a.subTotal) + inCents(a.tax), inCents(a.total), where);
  for (const key of ["subTotal", "tax", "total"])
    assert.equal(
      amounts.reduce((sum, a) => sum + inCents(a[key]), 0),
      inCents(totals[key]),
      `${key} of ${where}`,
    );
  return amounts;
}

test("the tax column adds up to the VAT line", () => {
  const lines = [line(2.25), line(2.25), line(2.25)];
  assert.deepEqual(saleTotals(lines, 0.15), { subTotal: 6.75, tax: 1.01, total: 7.76 });
  assert.deepEqual(
    assertAddsUp(lines, 0.15).map((a) => a.tax),
    [0.33, 0.34, 0.34],
  );
});

test("a price entered with the tax included keeps its total", () => {
  assert.deepEqual(saleLineAmounts([line(10.4348)], 0.15), [
    { subTotal: 10.43, tax: 1.57, total: 12 },
  ]);
});

test("with no tax, the sub-total is the total", () => {
  for (const a of assertAddsUp([line(10.4348), line(10.4348)], 0)) {
    assert.equal(a.tax, 0);
    assert.equal(a.subTotal, a.total);
  }
});

test("a line without a price has no amounts", () => {
  assert.deepEqual(saleLineAmounts([line(null, 2), line(1)], 0.15), [
    null,
    { subTotal: 1, tax: 0.15, total: 1.15 },
  ]);
  assert.deepEqual(saleLineAmounts([], 0.15), []);
});

test("no line has a negative tax", () => {
  const lines = [line(0.0021, 3), line(0.053, 5), line(49.6632, 2), line(9.7587, 3)];
  for (const a of assertAddsUp(lines, 0.01)) assert.ok(a.tax >= 0);
});

test("the columns add up for many combinations", () => {
  const prices = [0.01, 0.05, 0.99, 2.25, 4.5, 10.4348, 33.3333, 1234567.89];
  for (const taxPercent of [0, 0.01, 0.05, 0.075, 0.14, 0.15, 0.2])
    for (const a of prices)
      for (const b of prices)
        for (const c of prices)
          assertAddsUp([line(a), line(b, 2), line(c, 3), line(a, 7)], taxPercent);
});
