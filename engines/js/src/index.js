// Public API of the JS engine: the v3 detector (classify, inspect, scoreClasses), the pack loaders and the request/catalog helpers.
// Proven by: test/inspect.test.js, test/catalog.test.js, test/crossengine.test.js (the same answers as the PHP engine).
import { createRequire } from "node:module";
import { dirname } from "node:path";
import { loadPack } from "./pack/load.js";
import { loadCatalog, matchCatalog, matchPath, swagger2ToOpenapi } from "./request/catalog.js";
import { observeHar, observeParamlog, observation, pathParams } from "./request/observe.js";
import { classify, inspect, scoreClasses } from "./v3/score.js";

// Resolves @waffle/rules relative to this library (not to the entry script, which breaks for
// `node -e`, REPLs and bins installed elsewhere). Pass `from` (a file path or URL) to override.
export async function loadInstalledPack(from = import.meta.url) {
  const require = createRequire(from);
  const packFile = require.resolve("@waffle/rules/pack.json");
  return loadPack(dirname(packFile));
}

export { classify, inspect, loadCatalog, loadPack, matchCatalog, matchPath, observeHar, observeParamlog, observation, pathParams, scoreClasses, swagger2ToOpenapi };
