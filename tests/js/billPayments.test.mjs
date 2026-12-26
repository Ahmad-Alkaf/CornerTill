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
const { canRemovePayment, editPayment, paymentState } =
  await load("billPayments");
const { saleTotals } = await load("saleValues");
const { amountText, parseAmount } = await load("amount");

const pay = (...amounts) => amounts.map((amount) => ({ amount }));
const state = (total, cashReceived, payments = [], paidAtSale = null) =>
  paymentState(total, { cashReceived, paidAtSale, payments });

test("a sale that is paid in full owes nothing", () => {
  assert.deepEqual(state(44, 44), {
    paidAtSale: 44, change: 0, paid: 44, owed: 0, status: "paid",
  });
  assert.deepEqual(state(44, 50), {
    paidAtSale: 44, change: 6, paid: 44, owed: 0, status: "paid",
  });
  // Paid digitally: no cash amount.
  assert.deepEqual(state(44, null), {
    paidAtSale: 44, change: 0, paid: 44, owed: 0, status: "paid",
  });
  assert.equal(state(0, 0).status, "paid");
});

test("a sale on credit, and its later payments", () => {
  assert.deepEqual(state(320, 0), {
    paidAtSale: 0, change: 0, paid: 0, owed: 320, status: "unpaid",
  });
  assert.deepEqual(state(320, 100, pay(120)), {
    paidAtSale: 100, change: 0, paid: 220, owed: 100, status: "part",
  });
  assert.equal(state(320, 0, pay(120, 200)).status, "paid");
});

test("an edited bill keeps the money of the sale", () => {
  // A note of 500 for 320. One more item: 370. The customer pays 50 now, or later.
  assert.deepEqual(state(370, 500, pay(50), 320), {
    paidAtSale: 320, change: 0, paid: 370, owed: 0, status: "paid",
  });
  assert.deepEqual(state(370, 500, [], 320), {
    paidAtSale: 320, change: 0, paid: 320, owed: 50, status: "part",
  });
  // Another item at the same price.
  assert.equal(state(320, 500, [], 320).change, 180);
  // An item comes back: 270. The shop gives back 50.
  assert.deepEqual(state(270, 320, pay(-50), 320), {
    paidAtSale: 320, change: 0, paid: 270, owed: 0, status: "paid",
  });
  // Paid digitally, and one more item that is not paid yet.
  assert.deepEqual(state(370, null, [], 320), {
    paidAtSale: 320, change: 0, paid: 320, owed: 50, status: "part",
  });
  // The payment was a mistake: nothing was paid at the sale.
  assert.equal(state(370, 0, [], 0).status, "unpaid");
});

test("the sums have no rounding error", () => {
  assert.equal(state(0.3, 0.1, pay(0.1, 0.1)).owed, 0);
  assert.equal(state(1234567.89, 0.01, pay(0.02)).owed, 1234567.86);
});

test("the edit window: the customer pays the difference, or the shop gives it back", () => {
  const cash = (amount) => ({ amount, method: "cash" });
  const digital = (amount) => ({ amount, method: "digital" });
  // [cash at the sale of 320, later payments, paid, the method to give money back]
  const sales = [
    [320, [], 320, "cash"],
    [null, [], 320, "digital"],
    [500, [], 320, "cash"], // a large note
    [100, [], 100, "cash"],
    [100, [cash(50)], 150, "cash"],
    [100, [cash(50), digital(70)], 220, "digital"],
    [0, [digital(200), cash(120)], 320, "cash"],
    [100, [digital(220), cash(-50)], 270, "digital"],
    [0, [], 0, "cash"],
  ];
  for (const [cashReceived, payments, paid, back] of sales) {
    const bill = { cashReceived, payments };
    const before = paymentState(320, bill);
    for (const total of [352, 320, 288, 50]) {
      const name = JSON.stringify({ cashReceived, payments, total });
      const edit = editPayment(total, bill, before, {});
      assert.equal(edit.paid, paid, name);
      assert.equal(edit.difference, total - paid, name);
      // No answer yet, but a customer with a debt still pays later.
      const answer = total < paid ? back : total > paid && paid < 320 ? "later" : null;
      assert.equal(edit.rest, answer, name);
      // The answers of the cashier. Each one is only for its direction.
      const chosen = editPayment(total, bill, before, { rest: "digital", giveBack: "cash" });
      assert.equal(chosen.rest, total > paid ? "digital" : total < paid ? "cash" : null, name);
    }
  }
});

test("the edit window: a payment at the sale that was entered wrong", () => {
  const bill = { cashReceived: 500, payments: pay(20) };
  const before = paymentState(340, { ...bill, paidAtSale: 320 });
  const edit = (total, amount, method = "cash") =>
    editPayment(total, bill, before, { salePayment: { amount, method } });
  assert.deepEqual(edit(340, 320), { paid: 340, difference: 0, rest: null });
  // The customer had paid the forgotten item.
  assert.deepEqual(edit(372, 352), { paid: 372, difference: 0, rest: null });
  assert.deepEqual(edit(340, 0.1), { paid: 20.1, difference: 319.9, rest: null });
  assert.equal(edit(340, 330, "digital").difference, -10);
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
