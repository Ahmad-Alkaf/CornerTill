import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import test from "node:test";
import ts from "typescript";

// The file has no imports, so its JavaScript runs alone.
const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");
const { outputText } = ts.transpileModule(
  read("resources/js/Utilities/customerName.ts"),
  { compilerOptions: { module: ts.ModuleKind.ESNext, target: ts.ScriptTarget.ES2020 } },
);
const { matchingCustomers, MAX_NAME, nameKey } = await import(
  "data:text/javascript," + encodeURIComponent(outputText)
);

test("the key of a name is the same as on the server", () => {
  for (const [name, key] of JSON.parse(read("tests/customer-names.json")).keys)
    assert.equal(nameKey(name), key, JSON.stringify(name));
});

test("the key has at most as many letters as the server stores", () => {
  assert.equal(nameKey("ﷺ".repeat(MAX_NAME)).length, MAX_NAME);
  assert.equal([...nameKey("😀".repeat(MAX_NAME + 1))].length, MAX_NAME);
});

test("the page offers a name for the same texts as the search on the server", () => {
  for (const [text, name, isFound] of JSON.parse(read("tests/customer-names.json")).search)
    assert.equal(matchingCustomers([{ name }], text).length === 1, isFound, `${text} in ${name}`);
});

test("the page offers the customers whose name has the typed text", () => {
  const customers = ["Abu Omar", "Omar Ali", "omar", "Sara", "أحمد، عمارة ٤"].map((name) => ({ name }));
  const names = (text) => matchingCustomers(customers, text).map((c) => c.name);

  // First the same name, then the names that start with the text.
  assert.deepEqual(names("Omar"), ["omar", "Omar Ali", "Abu Omar"]);
  // Last the names that have each word.
  const words = ["Ali Omar", "Omar Hassan Ali", "Sara", "Abu Omar Ali", "Omar Ali 4"].map((name) => ({ name }));
  assert.deepEqual(matchingCustomers(words, "omar ali").map((c) => c.name), ["Omar Ali 4", "Abu Omar Ali", "Ali Omar", "Omar Hassan Ali"]);
  assert.deepEqual(names("احمد عماره 4"), ["أحمد، عمارة ٤"]);
  // Many people write عبد الله without the space.
  const spaces = ["Sara", "محمد عبد الله", "عبد الله", "عبدالله"].map((name) => ({ name }));
  for (const text of ["عبدالله", "عبد الله"])
    assert.deepEqual(matchingCustomers(spaces, text).map((c) => c.name), ["عبد الله", "عبدالله", "محمد عبد الله"]);
  assert.deepEqual(names("nobody"), []);
  assert.deepEqual(names("  "), []);
});
