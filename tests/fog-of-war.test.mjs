import test from "node:test";
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";

async function source(path) {
  return readFile(new URL(`../${path}`, import.meta.url), "utf8");
}

test("le contrat backend borne les masques de brume, murs et vision par niveau", async () => {
  const domains = await source("api/v1/domains.php");
  const vision = domains.slice(domains.indexOf("function applicationComputeBaseVisionMask"), domains.indexOf("function applicationVisionCoversPoint"));
  assert.match(domains, /XAR_FOG_RASTER_MINIMUM = 32/);
  assert.match(domains, /XAR_FOG_RASTER_MAXIMUM = 512/);
  assert.match(domains, /XAR_FOG_MASK_MAXIMUM_LENGTH = 44000/);
  assert.match(domains, /function applicationActiveMapFogState/);
  assert.match(domains, /function applicationActiveMapOcclusionState/);
  assert.match(domains, /function applicationResolveWallCollision/);
  assert.match(domains, /0\.02 \/ \$rasterDistance/);
  assert.match(domains, /\$pointAt\(\$low, 6\)/);
  assert.match(domains, /\$collidesPoint\(\$safePoint\)/);
  assert.match(domains, /function applicationComputeVisionMask/);
  assert.match(vision, /\$wallEncountered = false/);
  assert.match(vision, /if \(\$wallEncountered && !\$cellIsWall\)[\s\S]*?break/);
  // The same ellipse is now precomputed per column/row. Exact masks are
  // exercised against the previous engine by vision-cache-geometry.php.
  assert.match(vision, /\$delta = \(\$column - \$centerX\) \/ \$radiusX;\s*\$ellipseXSquares\[\$column\] = \$delta \* \$delta/);
  assert.match(vision, /\$delta = \(\$row - \$centerY\) \/ \$radiusY;\s*\$ellipseYSquares\[\$row\] = \$delta \* \$delta/);
  assert.match(vision, /if \(\$step > \$safeSteps && \$ellipseXSquares\[\$column\] \+ \$ellipseYSquares\[\$row\] > 1\.0 \+ 1\.0e-12\)[\s\S]*?break/);
  assert.match(vision, /\$firstWallBodyReachesCell/);
  assert.match(vision, /foreach \(\$wallCellIndexes as \$cellIndex\)/);
  assert.match(vision, /if \(\$firstWallBodyReachesCell\(\$centerX, \$centerY, \$column, \$row\)\)/);
  assert.doesNotMatch(vision, /if \(\$step > 0 && applicationMaskBit\([^\n]+\)\) \{\s*break;/s);
  assert.match(domains, /preg_match\('\/\^\[A-Za-z0-9_-\]\*\$\/D'/);
  assert.match(domains, /strlen\(\$decoded\) === \$expectedLength/);
  assert.match(domains, /validApplicationMapFogState\(\$payload\)/);
  assert.match(domains, /validApplicationMapFogState\(\$payload\['map'\]\)/);
  assert.match(domains, /invalid_map_fog/);
});

test("la projection masque les pions sous la brume tout en relayant les pings du niveau actif", async () => {
  const online = await source("api/v1/online.php");
  const projection = online.slice(online.indexOf("function publicPlayerState"), online.indexOf("function requestedOnlineStateRevision"));
  assert.match(projection, /\$fog = applicationActiveMapFogState/);
  assert.match(projection, /\$occlusion = applicationActiveMapOcclusionState/);
  assert.match(projection, /\$baseVisionMask = applicationComputeVisionRenderMask/);
  assert.match(projection, /\$visionMask=applicationApplyMistVisionMask\(\$baseVisionMask,\$mistVision\)/);
  assert.match(projection, /\$strictMask = \[\.\.\.\$baseVisionMask, 'version' => XAR_FOG_MASK_VERSION\]/);
  assert.match(projection, /\$strictVisionCoversPoint = applicationMaskPointTester\(\$strictMask\)/);
  assert.match(projection, /\$baseStrictPointIsHidden = static fn[^\n]*=> \$fogCoversPoint\(\$x, \$y\)\s*\|\| \$strictVisionCoversPoint\(\$x, \$y\)/);
  assert.match(projection, /\$viewerIsIsolated/);
  assert.match(projection, /\$vision\['shared'\]/);
  assert.match(projection, /\$isolatedPlayerIds\[\$controllerId\]/);
  assert.match(projection, /\$pointIsHidden = static fn[^\n]*=> \$fogCoversPoint\(\$x, \$y\)\s*\|\| \$tokenVisionCoversPoint\(\$x, \$y\)/);
  assert.match(projection, /\$tokenInView = applicationTerrainBarrierPointVisible\(\$token,\$map,static fn\(\$x,\$y\)=>!\$pointIsHidden\(\$x,\$y\)\)/);
  assert.match(projection, /if \(!\$owned && !\$tokenInView\) \{\s*continue;/);
  assert.match(projection, /unset\(\$map\['layers'\]\)/);
  assert.match(projection, /unset\(\$map\['walls'\]\)/);
  assert.match(projection, /\$map\['fog'\] = \$fog/);
  assert.match(projection, /\$map\['visionMask'\] = \$visionMask/);
  assert.doesNotMatch(projection, /\|\| \$strictPointIsHidden\(\$ping\['x'\]/);
  assert.match(projection, /'size' => \(float\) \(\$token\['size'\] \?\? 40\)/);
});

test("la commande de déplacement arbitre le trajet Joueur et la destination MJ avec le mur autoritaire", async () => {
  const online = await source("api/v1/online.php");
  const movement = online.slice(online.indexOf("} elseif ($command === 'token.move')"), online.indexOf("} elseif ($command === 'token.resource.adjust')"));
  assert.match(movement, /\$mapKey = 'map:' \. \$moveSceneId/);
  assert.match(movement, /\$moveSceneId = \$requestedSceneId/);
  assert.match(movement, /\$isGm && \(\$arguments\['assisted'\] \?\? false\) !== true \? applicationResolveGmTokenPlacement\(/);
  assert.match(movement, /\$gmSilkWebPlacement\s*=\s*\$isGm\s*&&\s*empty\(\$token\['terrainBarrier'\]\)\s*&&\s*applicationIsSilkWeb\(\$token\)/);
  assert.match(movement, /\$freeObjectPlacement\s*=\s*\$gmSilkWebPlacement\s*\|\|\s*\$isGm\s*&&\s*applicationIsRectangularObstacle\(\$token\)/,
    'la pose libre reste réservée au MJ pour les obstacles rectangulaires et les toiles');
  assert.match(movement, /if \(!\$freeObjectPlacement && \(!\$isGm \|\| \(\$arguments\['assisted'\] \?\? false\) === true\)\)/,
    'les déplacements Joueur et les déplacements assistés ordinaires conservent le contrôle de visibilité');
  assert.match(movement, /onlineMapMovementVisibility\(\$connection, \$records, \$map, \$accountId, \$moveSceneId, \$sceneTokens\)/);
  assert.match(movement, /applicationComputeVisionMask\(\$occlusion, \$origins/);
  assert.match(movement, /applicationActiveMapOcclusionState\(\$map, \$sceneTokens\)/);
  assert.match(movement, /findApplicationVisibleTokenPath\(/);
  assert.match(movement, /\$movedIds = array_fill_keys\(\$movingIds, true\);\s*\$contactStarts = \[\];\s*foreach \(\$sceneTokens as \$moved\) \{\s*\$movedId = \$moved\['id'\];\s*if \(!isset\(\$movedIds\[\$movedId\]\)\) continue;/);
  assert.match(movement, /\$moved\['x'\]=\$resolved\['x'\];\$moved\['y'\]=\$resolved\['y'\]/);
  assert.match(movement, /if\(\$movedId===\$storedMovementToken\['id'\]\)\$token=\$moved/);
  assert.match(movement, /\$positionChanged/);
  assert.match(movement, /if \(\$positionChanged\)[\s\S]*?\$moved\['_movedAt'\]/);
  assert.doesNotMatch(movement, /\$moved\['_movedAt'\][\s\S]*?if \(\$positionChanged\)/);
  assert.match(movement, /\$result\['blockedByWall'\] = \$resolved\['blocked'\]/);
  assert.match(movement, /\$result\['positionChanged'\] = \$positionChanged/);
  assert.match(movement, /\$result\['tokenDomain'\]/);
});
