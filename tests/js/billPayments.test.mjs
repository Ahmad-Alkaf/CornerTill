import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import ts from "typescript";

// The files have only type imports, so their JavaScript runs alone.
async function load(name) {
  const source = readFileSync(
    new URL(`../../resources/js/Utilities/${name}.ts`, import.meta.url),
    "utf8",
  );
  const { outputText } = ts.transpileModule(source, {
    compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2020 },
  });
  return import("data:text/javascript," + encodeURIComponent(outputText));
}
const { canRemovePayment, paymentDifference, paymentState, unpaidRest } =
  await load("billPayments");
const { saleTotals } = await load("saleValues");
const { amountText, parseAmount } = await load("amount");

const pay = (...amounts) => amounts.map((amount) => ({ amount }));

test("a sale that is paid in full owes nothing", () => {
  assert.deepEqual(paymentState(44, 44), {
    paidAtSale: 44, change: 0, paid: 44, owed: 0, status: "paid",
  });
  assert.deepEqual(paymentState(44, 50), {
    paidAtSale: 44, change: 6, paid: 44, owed: 0, status: "paid",
  });
  // Paid digitally: no cash amount.
  assert.deepEqual(paymentState(44, null), {
    paidAtSale: 44, change: 0, paid: 44, owed: 0, status: "paid",
  });
  assert.equal(paymentState(0, 0).status, "paid");
});

test("a sale on credit, and its later payments", () => {
  assert.deepEqual(paymentState(320, 0), {
    paidAtSale: 0, change: 0, paid: 0, owed: 320, status: "unpaid",
  });
  assert.deepEqual(paymentState(320, 100, pay(120)), {
    paidAtSale: 100, change: 0, paid: 220, owed: 100, status: "part",
  });
  assert.equal(paymentState(320, 0, pay(120, 200)).status, "paid");
  // The shop gave back 160 after the bill became smaller.
  assert.deepEqual(paymentState(160, 100, pay(220, -160)), {
    paidAtSale: 100, change: 0, paid: 160, owed: 0, status: "paid",
  });
});

test("the sums have no rounding error", () => {
  assert.equal(paymentState(0.3, 0.1, pay(0.1, 0.1)).owed, 0);
  assert.equal(paymentState(1234567.89, 0.01, pay(0.02)).owed, 1234567.86);
});

test("the payment window: change, debt, and money to give back", () => {
  assert.equal(paymentDifference(320, 320), 0);
  assert.equal(paymentDifference(320, 400), 80);
  assert.equal(paymentDifference(320, 100), -220);
  assert.equal(paymentDifference(0.3, 0.1, pay(0.1, 0.1)), 0);
  assert.equal(paymentDifference(32, 100, pay(120, 100)), 288);
  assert.ok(!Object.is(paymentDifference(5, 5), -0));
});

test("the payment window: the part that is not paid", () => {
  const bill = (total, cashReceived, payments = []) => ({
    total, cashReceived, payments,
  });
  // A new bill (the page has null as the edited bill).
  assert.equal(unpaidRest(44, 44, null), 0);
  assert.equal(unpaidRest(44, 50, null), 0);
  assert.equal(unpaidRest(44, 10, null), 34);
  assert.equal(unpaidRest(44, null, null), 0);
  // One more item on an edited bill: 44 to 59.
  assert.equal(unpaidRest(59, 44, bill(44, 44)), 15);
  assert.equal(unpaidRest(59, 4, bill(44, 4, pay(40))), 15);
  assert.equal(unpaidRest(59, 59, bill(44, 44)), 0);
  // It was paid digitally: 44. Not when the cashier selects "Digital payment" now.
  assert.equal(unpaidRest(59, null, bill(44, null)), 15);
  assert.equal(unpaidRest(59, null, bill(44, 44)), 0);
  // A smaller bill has no rest.
  assert.equal(unpaidRest(29, null, bill(44, null)), 0);
  assert.equal(unpaidRest(29, 4, bill(44, 4, pay(40))), 0);
});

test("an amount field: digits, decimal signs, and limits", () => {
  const read = (typed) => parseAmount(amountText(typed));
  for (const [typed, amount] of [
    ["320", 320], ["0", 0], ["", 0], ["12.", 12], ["12.5", 12.5], [".5", 0.5],
    ["3,5", 3.5], ["3,50", 3.5], ["1,250", 1250], ["1,250.75", 1250.75], ["1,250,000", 1250000],
    ["٣٢", 32], ["٣٫٥", 3.5], ["١٬٢٥٠٫٥", 1250.5], ["٣،٥", 3.5], ["۳۲", 32],
    [" 32 $", 32], ["999999999", 999999999],
    ["12.345", null], ["0,500", null], ["1.2.3", null], ["1,2,3", null], [".", null],
    ["1000000000", null], ["6281006470101", null],
  ])
    assert.equal(read(typed), amount, typed);
  assert.equal(amountText("٣٢ abc"), "32");
});

test("a payment before money was given back cannot be removed", () => {
  const payments = [
    { id: "a", amount: 220, created_at: "2026-06-17T10:00:00.000000Z" },
    { id: "b", amount: -160, created_at: "2026-06-18T10:00:00.000000Z" },
    { id: "c", amount: 20, created_at: "2026-06-19T10:00:00.000000Z" },
  ];
  assert.deepEqual(
    payments.map((p) => canRemovePayment(p, payments)),
    [false, false, true],
  );
  assert.equal(canRemovePayment(payments[0], [payments[0]]), true);
});

// The PHP tests read the same file: the server stores the total of the receipt.
test("the totals of tests/sale-totals.json are the totals of the receipt", () => {
  const cases = JSON.parse(
    readFileSync(new URL("../sale-totals.json", import.meta.url), "utf8"),
  );
  for (const { lines, taxPercent, total } of cases)
    assert.equal(
      saleTotals(
        lines.map(([price, quantity]) => ({ price, quantity })),
        taxPercent,
      ).total,
      total,
      JSON.stringify({ lines, taxPercent }),
    );
});
