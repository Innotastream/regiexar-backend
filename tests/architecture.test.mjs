import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import test from "node:test";

const root = new URL("../", import.meta.url);
const read = (relative) => readFile(new URL(relative, root), "utf8");

const expectedSharedGmCommands = "timer.delete luck.reset unit.friendly-fire mechanics.command passage.create passage.visibility passage.edit passage.link passage.remove passage.use ensure-player admin.character.delete token.move token.mount door.interact rest.announce item.category.create item.template.delete item.quick.create item.equipment.create item.equipment.update item.equipment.set item.equipment.set.delete item.equipment.equip item.vessel.request item.vessel.resolve item.activate item.trap.resolve item.use.cancel item.defenses.select item.opposition item.opposition.validate item.template.create item.template.update item.spawn item.move item.configure item.transfer item.drop item.pickup item.loot item.favorite.set item.consume item.effects.rest item.destroy tokens.layers tokens.transform token.clone token.reinforce token.conditions.update character.conditions.update light.carry token.resource.adjust ability.use ability.complex ability.resolve ability.check.respond token.roll roll.reveal combat.effect.remove combat.effect.stack combat.effect.periodic-hp combat.dot.resolve action.undo token.attack token.attack.oppose token.attack.area.oppose token.attack.resolve token.attack.area.resolve ping".split(" ");
function assertSharedGmCommands(source) {
  const guard = source.match(/if \(\$isGm && !in_array\(\$command, \[([^\]]+)\], true\) && !in_array\(\s*\$command,\s*\[([^\]]+)\],\s*true\s*\)\)/);
  assert.ok(guard, "la liste commune doit rester sous le contrôle du mode MJ");
  const parseCommands = (list) => [...list.matchAll(/'([^']+)'/g)].map((match) => match[1]).sort();
  assert.deepEqual(parseCommands(guard[1]), ["ability.cooldown.start", "ability.mixture", "character.recover-pdf", "chrono", "map.animation", "map.blood-tracking", "map.time-weather", "rest.recover", "stat.duel.start", "strategy-break", "table-tokens", "token.attack.series", "token.initiative.batch"]);
  const actual = parseCommands(guard[2]);
  assert.equal(new Set(actual).size, actual.length, "aucune commande commune en double");
  assert.deepEqual(actual.sort(), [...expectedSharedGmCommands].sort());
}

const PHP_SOURCES = ["api/v1/ability-icon.php","api/v1/ability-stat-check.php","api/v1/ability-stat-check-online.php","tests/ability-stat-check-contract.php","tests/mysql-ability-stat-check.php","api/v1/character-lore.php", "tests/character-lore-contract.php","api/v1/index.php", "api/v1/online.php", "api/v1/domains.php", "api/v1/image-studio.php", "api/v1/ability-assistant.php", "api/v1/health-overlays.php", "api/v1/token-groups.php", "api/v1/token-pathfinding.php", "api/v1/complex-abilities.php", "api/v1/ability-effects.php", "api/v1/ability-use.php", "api/v1/ability-casting.php", "api/v1/ability-complex.php", "api/v1/tactical-rolls.php", "tests/complex-abilities-contract.php", "tests/ability-assistant-contract.php", "tests/ability-casting-contract.php", "tests/tactical-rolls-audio-contract.php", "tests/domain-backward-compatibility.php", "tests/tactical-lifecycle.php", "tests/client-policy.php", "tests/lighting-carry-cases.php", "index.php", "initialisation.php", "recuperation.php", "studio.php"];

PHP_SOURCES.push("api/v1/targeted-attack-authority.php","api/v1/deferred-defense-authority.php","api/v1/device-defense-gates.php","api/v1/complex-defense-gate.php","api/v1/weapon-turn-limits.php","tests/gm-defense-selection.php","tests/weapon-turn-authority.php");
PHP_SOURCES.push("api/v1/total-opposition.php","tests/total-opposition.php");

function phpBlocks(source) {
  return [...source.matchAll(/<\?php([\s\S]*?)(?:\?>|$)/g)].map((match) => match[1]).join("\n");
}

PHP_SOURCES.push("api/v1/diagnostics.php", "api/v1/runtime-diagnostics.php", "tests/diagnostics-contract.php", "tests/runtime-diagnostics-contract.php");
PHP_SOURCES.push("api/v1/diagnostic-collection.php", "tests/diagnostic-collection-contract.php");
PHP_SOURCES.push("api/v1/complex-movement.php", "tests/celestial-serpent-cases.php", "api/v1/damage-guard.php", "tests/native-abilities-contract.php");
PHP_SOURCES.push("tests/mysql-history-retention.php", "tests/mysql-character-lore.php");
PHP_SOURCES.push('api/v1/unit-authority.php','api/v1/device-items.php','api/v1/map-passages.php','api/v1/token-spacing.php','tests/unit-inventory-contract.php','tests/map-passages-contract.php');
PHP_SOURCES.push('api/v1/attack-enhancements.php','api/v1/special-success.php','api/v1/strategy-break.php','tests/attack-enhancements-contract.php','tests/attack-enhancements-lifecycle.php','tests/special-success-contract.php','tests/strategy-break-contract.php','tests/fog-sight-contract.php');
PHP_SOURCES.push('api/v1/chrono.php','tests/chrono-contract.php');
PHP_SOURCES.push('api/v1/armor-reduction.php','tests/armor-reduction.php');
PHP_SOURCES.push('api/v1/movement-effect-projection.php','tests/movement-effect-projection.php');
PHP_SOURCES.push('api/v1/item-destruction.php','tests/item-destruction.php');
PHP_SOURCES.push('api/v1/terrain-effects.php','tests/terrain-effects.php');
PHP_SOURCES.push('api/v1/spell-visuals.php','tests/spell-visuals.php');
PHP_SOURCES.push('api/v1/map-animation-recipes.php','tests/map-animation-recipes.php');
PHP_SOURCES.push('api/v1/character-pdf-recovery.php','tests/character-pdf-recovery.php');

function balancedPhpDelimiters(source) {
  const code = phpBlocks(source);
  const stack = [];
  const pairs = new Map([[")", "("], ["]", "["], ["}", "{"]]);
  let quote = "";
  let lineComment = false;
  let blockComment = false;
  for (let index = 0; index < code.length; index += 1) {
    const character = code[index];
    const next = code[index + 1] ?? "";
    if (lineComment) {
      if (character === "\n") lineComment = false;
      continue;
    }
    if (blockComment) {
      if (character === "*" && next === "/") {
        blockComment = false;
        index += 1;
      }
      continue;
    }
    if (quote) {
      if (character === "\\") {
        index += 1;
      } else if (character === quote) {
        quote = "";
      }
      continue;
    }
    if (character === "/" && next === "/" || character === "#") {
      lineComment = true;
      if (character === "/") index += 1;
      continue;
    }
    if (character === "/" && next === "*") {
      blockComment = true;
      index += 1;
      continue;
    }
    if (character === "'" || character === '"') {
      quote = character;
      continue;
    }
    if ("([{ ".includes(character) && character !== " ") stack.push(character);
    if (pairs.has(character) && stack.pop() !== pairs.get(character)) return false;
  }
  return !quote && !blockComment && stack.length === 0;
}

test("les sources PHP ont des délimiteurs structurels équilibrés", async () => {
  for (const file of PHP_SOURCES) {
    assert.equal(balancedPhpDelimiters(await read(file)), true, file);
  }
});

test("aucune source PHP ne redéclare une fonction de premier niveau", async () => {
  for (const file of PHP_SOURCES) {
    const names = [...phpBlocks(await read(file)).matchAll(/^\s*function\s+([A-Za-z_][A-Za-z0-9_]*)\s*\(/gm)]
      .map((match) => match[1]);
    const seen = new Set();
    const duplicates = names.filter((name) => seen.has(name) || !seen.add(name));
    assert.deepEqual([...new Set(duplicates)], [], file);
  }
});

test("le backend partage la file Codex, porte les nouveaux schémas et conserve le domaine chance", async () => {
  const [index, domains, manifest] = await Promise.all([read("api/v1/index.php"), read("api/v1/domains.php"), read("manifest.json")]);
  assert.match(index, /XAR_BACKEND_VERSION = '0\.19\.47'/);
  assert.match(index, /XAR_BACKEND_BUILD = 'client-4-6-2-inspection-bourse-20261215-1'/);
  assert.match(index, /'build' => XAR_BACKEND_BUILD/);
  assert.match(index, /revisioned_domains_and_media_retention/);
  assert.match(index, /private_codex_image_studio/);
  assert.match(index, /shared_regie_codex_queue/);
  assert.match(index, /stable_character_health_overlays/);
  assert.match(index, /image_studio_conversations/);
  assert.match(index, /image_studio_messages/);
  assert.match(index, /image_studio_regie_service/);
  assert.match(index, /image_reference_catalog/);
  assert.match(index, /application_domain_clock/);
  assert.match(index, /bounded_runtime_maintenance_and_release_cleanup/);
  assert.match(index, /session_schema_12_map_walls_and_dynamic_vision/);
  assert.match(index, /session_schema_13_map_effect_presets_and_scene_bound_moves/);
  assert.match(index, /session_schema_14_typed_damage_armor_and_targeted_attacks/);
  assert.match(index, /session_schema_15_opposed_attacks_and_private_player_activity/);
  assert.match(index, /session_schema_16_undoable_resources_and_gm_creature_attacks/);
  assert.match(index, /VALUES \(18, :name, :checksum\)/);
  assert.match(index, /VALUES \(19, :name, :checksum\)/);
  assert.match(index, /ability_assistant_conditions_and_completion_sounds/);
  assert.match(index, /ability_assistant_conversations/);
  assert.match(index, /ability_assistant_messages/);
  assert.match(index, /ability_assistant_reports/);
  assert.match(index, /ability_sound_assets/);
  assert.match(index, /readonly_character_luck_statistics_domain/);
  assert.match(index, /unset\(\$entry\['operation'\], \$entry\['undo'\]\)/);
  assert.match(index, /\$attack\['attackerRole'\] = 'player'/);
  assert.match(index, /\$receipt\['attack'\]\['attackerRole'\] = 'player'/);
  assert.match(index, /\$activity\['resourceReceipts'\] = \[\]/);
  assert.match(index, /SMALLINT UNSIGNED NOT NULL DEFAULT 16/);
  assert.match(index, /state_schema_version = :state_schema_version/);
  assert.match(index, /SMALLINT UNSIGNED NOT NULL DEFAULT 19/);
  assert.match(domains, /XAR_SESSION_SCHEMA_VERSION = 22/);
  assert.match(domains, /legacyStateToDomains/);
  assert.match(domains, /readonly_luck_domain/);
  assert.match(domains, /\['table', 'roster', 'luck', 'items', 'devices', 'activity', 'audio'\]/);
  assert.match(domains, /\} else \{\s*\$detailKeys\[\] = 'detached-combat';\s*\}/);
  assert.match(domains, /if \(\$hasSceneKey && !\$hasActiveScene\) \$records \+= applicationDomainRecords\(\$connection, \['detached-combat'\]\)/);
  assert.equal(JSON.parse(manifest).backendVersion, "0.19.47");
  assert.equal(JSON.parse(manifest).announcedApplicationVersion, "4.6.2");
  assert.equal(JSON.parse(manifest).databaseSchemaVersion, 35);
  assert.match(index, /migratePrivateTable\(\$connection\)/);
  assert.equal(JSON.parse(manifest).imageStudioMinimumApplicationVersion, "2.1.0");
  assert.equal(JSON.parse(manifest).abilityAssistantMinimumApplicationVersion, "3.3.5");
});

test("le livre de quête dispose d’une route privée distincte des projections historiques", async () => {
  const [index, quests, domains, online] = await Promise.all([
    read("api/v1/index.php"),
    read("api/v1/quest-book.php"),
    read("api/v1/domains.php"),
    read("api/v1/online.php"),
  ]);
  assert.match(index, /if \(\$route === '\/api\/v1\/session\/quests'\) \{\s+serveQuestBook/);
  assert.match(index, /if \(\$route === '\/api\/v1\/session\/quests\/images\/upload'\) \{\s+requireMethod\(\$method, \['POST'\]\);\s+uploadOnlineMedia\(\$connection, \$configuration, questImage: true\)/);
  assert.match(quests, /function serveQuestBook[\s\S]*?requireIdentity\(\$connection\)/);
  assert.match(quests, /CREATE TABLE IF NOT EXISTS quest_book_entries/);
  assert.match(quests, /CREATE TABLE IF NOT EXISTS quest_book_media_refs/);
  assert.match(quests, /function questBookReadImage[\s\S]*?questBookCanRead[\s\S]*?includeQuestImage: true/);
  for (const source of [domains, online]) {
    assert.doesNotMatch(source, /quest_book_(?:entries|receipts)|questBook(?:View|Projection|ReadEntries)/);
  }
});

test("les calques PV sont publics en lecture seule, stables et gérés uniquement par le MJ", async () => {
  const [index, online, overlays, rules] = await Promise.all([
    read("api/v1/index.php"),
    read("api/v1/online.php"),
    read("api/v1/health-overlays.php"),
    read(".htaccess")
  ]);
  assert.match(index, /character_health_overlays/);
  assert.match(index, /uq_character_health_overlays_slug/);
  assert.match(index, /handlePublicHealthOverlayRoute\(\$connection, \$route, \$method, \$headOnly\)[\s\S]*?requireSupportedClient/);
  assert.match(overlays, /requireGmIdentity\(\$connection\)/);
  assert.match(overlays, /\['ensure', 'regenerate'\]/);
  assert.match(overlays, /if \(!is_array\(\$record\)\)[\s\S]*?randomToken\(\)/);
  assert.match(overlays, /elseif \(\$action === 'regenerate'\)[\s\S]*?public_slug = :public_slug/);
  assert.match(overlays, /'name' =>[\s\S]*?'color' =>[\s\S]*?'hp' =>[\s\S]*?'maxHp' =>[\s\S]*?'mana' =>[\s\S]*?'maxMana' =>[\s\S]*?'hasMana' =>[\s\S]*?'manaPercentage' =>[\s\S]*?'effect' =>/);
  assert.match(overlays, /preg_match\('\/\^#\[0-9a-f\]\{6\}\$\/iD',[\s\S]*?'#8d72cb'/);
  assert.match(overlays, /width:max-content;min-width:220px;max-width:none/);
  assert.doesNotMatch(overlays, /\.overlay\{[^}]*width:100%|max-width:360px/);
  assert.match(overlays, /color:var\(--character-color\);font:700 42px\/1 Georgia,serif/);
  assert.match(overlays, /white-space:nowrap;text-align:center/);
  assert.doesNotMatch(overlays, /\.name\{[^}]*text-overflow:ellipsis/);
  assert.match(overlays, /width:max-content;min-width:220px;max-width:none/);
  assert.match(overlays, /-webkit-text-stroke:1px #000/);
  assert.match(overlays, /id="name"[\s\S]*?id="health-value"[\s\S]*?id="mana"[\s\S]*?id="effect"/);
  assert.match(overlays, /manaRow\.hidden=health\.hasMana!==true/);
  assert.match(overlays, /nameNode\.textContent=[\s\S]*?healthValue\.textContent=[\s\S]*?manaValue\.textContent=[\s\S]*?effect\.textContent=/);
  assert.doesNotMatch(overlays, /portrait|conditions|secret|ownerPlayerId' =>/);
  assert.match(overlays, /frame-ancestors 'none'/);
  assert.match(rules, /\^health\/\[A-Za-z0-9_-\]\{43\}/);
  assert.match(online, /'playerControlled' => \$allied/);
  assert.match(online, /'usesCharacterSheet' => unitUsesCharacterSheet\(\$token\)/);
  assert.match(online, /'size' => \(float\) \(\$token\['size'\] \?\? 40\)/);
});

test("les jets sans token restent propriétaires et seuls statistique et Chance utilisent les modes", async () => {
  const online = await read("api/v1/online.php");
  const command = online.slice(online.indexOf("} elseif ($command === 'token.roll')"), online.indexOf("} elseif ($command === 'roll')"));
  assert.match(command, /\$characterId = trim/);
  assert.match(command, /'character:' \. \$characterId/);
  assert.match(command, /\(\$character\['ownerPlayerId'\] \?\? null\) !== \$accountId/);
  assert.match(command, /synchronizeOnlineCharacterToken\(\['characterId' => \$characterId\], \$character\)/);
  assert.match(command, /\['coin', 'luck', 'stat', 'hit', 'initiative', 'damage', 'ability', 'custom'\]/);
  assert.match(command, /\$rollMode = onlineRollModeForKind\(\$arguments\['rollMode'\] \?\? 'normal', \$kind\)/);
  assert.match(command, /\$eligibleD100 = in_array\(\$kind, \['stat', 'luck'\], true\)/);
  assert.match(command, /\$kind === 'luck'[\s\S]*?\$label = 'Chance'[\s\S]*?\$formula = '1d100'/);
  assert.match(command, /\$tokenKey !== '' && \$kind === 'initiative'/);
});

test("un jet de capacité journalise le même calcul pour le MJ et le joueur sans doubler les autres jets MJ", async () => {
  const [online, abilities, tactical] = await Promise.all([
    read("api/v1/online.php"), read("api/v1/ability-casting.php"), read("api/v1/tactical-rolls.php")
  ]);
  const simpleAbility = abilities.slice(abilities.indexOf("function onlineSimpleAbilityRoll"));
  assert.match(simpleAbility, /onlineAppendPlayerAction[\s\S]*?'kind' => 'ability'[\s\S]*?onlineAbilityRollBundle\(\$cast, \$effectRoll\)[\s\S]*?onlineStoreAbilityReceipt[\s\S]*?onlineAppendAbilityRollActions/);
  assert.match(simpleAbility, /onlineAbilityRollBundle\(\$cast, \$effectRoll\)/);
  assert.match(simpleAbility, /onlineAppendAbilityRollActions/);
  const journalStart = online.indexOf("$abilityRollAlreadyLogged = $command === 'token.roll'");
  const playerJournal = online.slice(journalStart, online.indexOf("$targetScenes = []", journalStart));
  assert.notEqual(journalStart, -1);
  assert.match(playerJournal, /\$abilityRollAlreadyLogged = \$command === 'token\.roll'[\s\S]*?\(\$arguments\['kind'\] \?\? ''\) === 'ability'/);
  assert.match(playerJournal, /if \(!\$abilityRollAlreadyLogged && in_array\(\$command, \['roll', 'token\.roll'\]/);
  const gmRoll = tactical.slice(tactical.indexOf("function onlineGmTacticalRoll"));
  assert.equal((gmRoll.match(/applicationRollActivityFields\(\$roll\)/g) ?? []).length, 1);
  assert.match(gmRoll, /onlineAppendPlayerAction[\s\S]*?applicationRollActivityFields\(\$roll\)/);
});

test("les attaques ciblées et opposées restent autoritaires sans divulguer l’armure", async () => {
  const [online, domains, effects] = await Promise.all([read("api/v1/online.php"), read("api/v1/domains.php"), read("api/v1/ability-effects.php")]);
  const retention = await read("api/v1/attack-receipt-retention.php");
  assert.ok(online.includes("require_once __DIR__.'/targeted-attack-authority.php'"));
  assert.match(online,/\$result=onlinePerformTargetAttack\(/);
  const dispatcher = online.slice(online.indexOf("} elseif ($command === 'token.attack')"), online.indexOf("} elseif ($command === 'ping')"));
  const oppose = online.slice(online.indexOf("function onlinePerformAttackOpposition("), online.indexOf("function onlinePerformAreaOppositions("));
  const areaOppose = online.slice(online.indexOf("function onlinePerformAreaOppositions("), online.indexOf("function commandOnlineState("));
  const resolve = online.slice(online.indexOf("function onlineResolvePendingAttackDecision("), online.indexOf("function onlineAutomaticDamageFamily("));
  const attack = [await read("api/v1/targeted-attack-authority.php"), oppose, dispatcher, resolve].join("\n");
  assert.match(dispatcher, /\$command === 'token\.attack\.oppose'\) \{\s*\$result = onlinePerformAttackOpposition\(/);
  assert.match(dispatcher, /\$command === 'token\.attack\.area\.oppose'\) \{\s*\$result = onlinePerformAreaOppositions\(\$connection, \$records, \$pending, \$identity, \$arguments, \$isGm, \$sceneId\)/);
  assert.match(areaOppose, /if \(!\$isGm\) rejectOnlineCommand\(\$connection, 403, [^;]+gm_required'\)/);
  assert.match(areaOppose, /onlinePerformAttackOpposition\(\$connection, \$records, \$pending, \$identity, \$defense, true, \$sceneId\)/);
  assert.match(areaOppose, /if \(!empty\(\$result\['discordContent'\]\)\) \$notifications\[\] = \$result\['discordContent'\];/);
  assert.doesNotMatch(areaOppose, /onlineAttackDiscordContent\(|tryPostOnlineDiscordText\(/);
  const applyDamage = online.slice(online.indexOf("function applyOnlineAttackDamage"), online.indexOf("function onlineAttackDiscordContent"));
  assert.match(attack, /onlineTokenControllerIdFromRecords/);
  assert.match(attack, /if \(\$isGm\)[\s\S]*?attack_source_not_visible[\s\S]*?attack_target_not_visible/);
  assert.doesNotMatch(attack, /attack_source_not_gm_creature|attack_target_not_player/);
  assert.match(attack, /if \(\$isGm\)[\s\S]*?\$source === \[\][\s\S]*?\$target === \[\][\s\S]*?\$source\['id'\]/);
  // An ability or weapon normally uses the caster's sight. Direct player
  // targets on the alternate path still require clear visibility.
  assert.match(attack, /\$sourceSight = !\$customArbitration[^;\n]+;/);
  assert.match(attack, /\$sourceVision = \$sourceSight \? onlineAbilitySourceVisibility\(\$map,\$source,\$sourceCharacter \?: null,\$sceneId\) : null;/);
  assert.match(attack, /\$targetVisible = \$sourceVision\['token'\] \?\? static function/);
  assert.match(attack, /\$directTargetVisible = !\$sourceSight && !\$isGm\s*\? onlineMapDirectAttackVisibility\([^;]+\) : \$targetVisible;/);
  assert.match(attack, /if \(!\$directTargetVisible\(\$target\)\) \{\s*rejectOnlineCommand\(\$connection,\s*403,[^;]+attack_target_hidden'\)/);
  const pendingParties = online.slice(online.indexOf("function onlinePendingAttackParties("), online.indexOf("function onlineAttackArmorPercent("));
  assert.match(pendingParties, /if \(!\$areaAttack && empty\(\$attack\['areaGateParentId'\]\)\) \{[\s\S]+?onlineMapDirectAttackVisibility\(/);
  assert.doesNotMatch(attack, /L’attaque ciblée doit être portée par un joueur/);
  assert.match(attack, /onlineAttackTargetVisible/);
  assert.match(attack, /normalizeOnlineWeaponAttacks/);
  assert.match(attack, /normalizeOnlineAbilities/);
  assert.match(attack, /findEntryIndex\(\$stats/);
  assert.match(attack, /onlineRollAttackDamage\(\[\.\.\.\$damageSpecification,'sceneId'=>\$sceneId\], \$target,null,onlineAttackEnhancementState\(/);
  assert.match(effects, /foreach \(\$selected\['components'\] as \$(\w+)\)[\s\S]*?onlineTypedDamageSummary\([^;]+\$target,\s*\$\1\['type'\]/);
  assert.match(effects, /\$type = \$attack\['damageType'\] \?\? 'physical';[\s\S]*?onlineTypedDamageSummary\(\$rawDamage,\s*\$target,\s*\$type,\s*\$attack\['damageElement'\] \?\? null\)/);
  assert.match(effects, /\$final \+= \$summary\['finalDamage'\]/);
  assert.match(attack, /\$combatActive = \(\$initiative\['active'\] \?\? false\) === true/);
  assert.match(attack, /elseif \(\$combatActive\)[\s\S]*?applyOnlineAttackDamage/);
  assert.match(attack, /else \{[\s\S]*?\$attack\['status'\] = 'pending'[\s\S]*?\$activity\['pendingAttacks'\]/);
  assert.match(attack, /\$command === 'token\.attack\.resolve'/);
  assert.match(attack, /\$arguments\['confirmed'\][\s\S]*?attack_confirmation_required/);
  assert.match(attack, /if \(\$decision === 'approve'\)[\s\S]*?applyOnlineAttackDamage/);
  assert.match(attack, /else \{[\s\S]*?\$attack\['status'\] = 'rejected'/);
  assert.match(applyDamage, /onlineTokenIsDead\(\$token, \$controllerId !== ''\)[\s\S]*?target_already_defeated/);
  assert.match(applyDamage, /if \(\$requestedDamage <= 0\)[\s\S]*?attack_damage_not_effective/);
  assert.match(applyDamage, /'characterId' => is_array\(\$character\) \? \$characterId : ''/);
  assert.match(attack, /Cette cible est déjà morte\.[\s\S]*?target_already_defeated/);
  assert.match(attack, /!in_array\(\$decision, \['approve', 'reject'\], true\)[\s\S]*?invalid_attack_decision/);
  assert.doesNotMatch(attack, /=== 'reject' \? 'reject' : 'approve'/);
  assert.match(attack, /count\(\$pendingAttacks\) >= XAR_PENDING_ATTACK_MAXIMUM[\s\S]*?pending_attack_capacity_reached/);
  assert.match(attack, /count\(\$receipts\) >= XAR_ATTACK_RECEIPT_MAXIMUM[\s\S]*?attack_receipt_capacity_reached/);
  assert.ok(attack.indexOf("if (is_array($deduplicatedAttack))") < attack.indexOf("count($receipts) >= XAR_ATTACK_RECEIPT_MAXIMUM"));
  assert.doesNotMatch(attack, /array_slice\(\$pendingAttacks, -100\)/);
  assert.doesNotMatch(attack, /array_slice\(\$receipts, -256\)/);
  assert.equal((attack.match(/onlineAttackDiscordContent\(\$attack\)/g) ?? []).length, 7, "chaque issue résolue possède un résumé, jamais une demande encore en attente");
  assert.match(attack, /status'\] = 'missed'[\s\S]{0,160}onlineAttackDiscordContent/);
  assert.match(attack, /status'\] = 'blocked'[\s\S]{0,160}onlineAttackDiscordContent/);
  assert.match(attack, /\$command === 'token\.attack\.oppose'/);
  assert.match(attack, /opposition_forbidden/);
  assert.match(attack, /opposition_receipt_forbidden/);
  assert.match(attack, /opposition_target_no_longer_adverse/);
  assert.match(attack, /\$receipts = onlineRetainedAttackReceipts\(\$activity, \$now\)/);
  assert.match(retention, /\$receipt\['expiresAt'\][\s\S]*?> \$now/);
  assert.match(retention, /\$activity\['pendingAttacks'\][\s\S]*?\$register\(\$pending, true\)/);
  assert.match(online, /\$attack\['status'\] \?\? ''\) !== 'awaiting-opposition'[\s\S]*?\$attack\['sceneId'\][\s\S]*?ownedByYou/);
  assert.match(oppose, /Cette cible est déjà morte\.[\s\S]*?target_already_defeated[\s\S]*?\$stats =/);
  assert.match(oppose, /\$target === \[\] && \$decision !== 'cancel'/);
  assert.match(oppose, /'opposition'\] = \[[^\]]*'requestId' => \$requestId[^\]]*'requestSignature' => \$oppositionRequestSignature[^\]]*'cancelled' => true[^\]]*'rolledByGm' => true/);
  assert.match(attack, /Jet d’opposition demandé/);
  assert.match(attack, /onlineAttackHistoryDetail\(\$attack/);
  assert.match(attack, /onlineAttackRequestSignature/);
  assert.match(attack, /attack_request_mismatch/);
  assert.match(online, /La recharge de cette compétence est gérée par son lancement et les rounds\./);
  assert.match(attack, /\$attackAction = onlineAppendPlayerAction[\s\S]*?onlineStoreAbilityReceipt[\s\S]*?\$attackAction\['id'\]/);
  assert.match(attack, /validationKind'\] = 'outcome'/);
  assert.match(attack, /provisionalStatus/);
  assert.match(attack, /onlineDefenderWinsOpposition/);
  assert.match(attack, /onlineAppendAppliedDamageAction/);
  assert.match(attack, /onlinePendingAttackParties/);
  assert.match(online, /function onlinePendingAttackParties[\s\S]*?attack_parties_changed/);
  assert.match(online, /\(\$attack\['attackerRole'\] \?\? 'player'\) !== 'gm'[\s\S]*?opposition_target_no_longer_adverse/);
  assert.match(attack, /\$attack\['status'\] = 'awaiting-opposition'/);
  assert.match(attack, /\$attack\['status'\] = 'defended'/);
  assert.match(attack, /La formule de dégâts mémorisée n’est plus valide/);
  const discord = online.slice(online.indexOf("function onlineAttackDiscordContent"), online.indexOf("function synchronizeOnlineCharacterToken"));
  assert.match(discord, /Jet ATK/);
  assert.match(discord, /Jet OPP/);
  assert.match(discord, /Jet DMG/);
  assert.match(discord, /onlineAttackDiscordModifierSummary/);
  assert.doesNotMatch(discord, /rawDamage|damageFormula|armorPercent|finalDamage|currentHp|maximumHp|previousHp/);
  assert.match(online, /function onlineDamageComponentDetail[\s\S]*?armure/);
  assert.match(online, /function onlineDamageCalculationDetail[\s\S]*?absorb/);
  assert.match(online, /function onlineAttackHistoryDetail/);
  assert.match(online, /breaksOpposition'[\s\S]*?requiresGmValidation'/);
  assert.match(online, /'token\.attack\.resolve'/);
  assert.match(online, /'token\.attack\.oppose'/);
  assert.match(domains, /XAR_SESSION_SCHEMA_VERSION = 22/);
  assert.match(domains, /pendingAttacks/);
  assert.match(domains, /attackReceipts/);
  assert.match(domains, /XAR_PENDING_ATTACK_MAXIMUM = 100/);
  assert.match(domains, /XAR_ATTACK_RECEIPT_MAXIMUM = 1024/);
  assert.match(domains, /XAR_PLAYER_ACTION_MAXIMUM = 300/);
  assert.match(domains, /XAR_PLAYER_ACTION_DETAIL_MAXIMUM_BYTES = 2000/);
  assert.match(domains, /pendingAttacks'\] \?\? \[\], XAR_PENDING_ATTACK_MAXIMUM/);
  assert.match(domains, /attackReceipts'\] \?\? \[\], XAR_ATTACK_RECEIPT_MAXIMUM/);
  assert.match(online, /for \(\$suffix = 2; isset\(\$seen\[\$id\]\); \$suffix \+= 1\)/);
  assert.match(domains, /applicationDamageType\(\$payload\['damageType'\]\) === null/);
});

test("la commande ciblée déplace les tokens MJ et Joueur sans élargir les droits Joueur", async () => {
  const [online, domains, moveProjection] = await Promise.all([read("api/v1/online.php"), read("api/v1/domains.php"), read("api/v1/movement-effect-projection.php")]);
  const command = online.slice(online.indexOf("} elseif ($command === 'token.move')"), online.indexOf("} elseif ($command === 'ping')"));
  assert.ok(command.indexOf("tacticalSync']['paused") < command.indexOf("if ($token === []"));
  assert.match(command, /if \(!\$isGm && \(\$table\['tacticalSync'\]\['paused'\]/);
  assert.match(command, /\$requestedSceneId = trim/);
  assert.match(command, /\$requestedSceneId === '' \|\| \(!\$isGm && \$requestedSceneId !== \$sceneId\)/);
  assert.match(command, /\$moveSceneId = \$requestedSceneId/);
  assert.ok(command.indexOf("if ($moveSceneId === '')") < command.indexOf("onlineTokenDomainKey"));
  assert.match(command, /onlineTokenDomainKey\(\$moveSceneId/);
  assert.match(command, /\$initiativeKey = 'initiative:' \. \$moveSceneId/);
  assert.match(command, /\$mapKey = 'map:' \. \$moveSceneId/);
  assert.match(command, /\$movementOverrides = is_array\(\$initiative\['movementOverrides'\]/);
  assert.match(command, /if \(!\$isGm && \(\$initiative\['active'\] \?\? false\) === true\)/);
  assert.match(command, /\$activeId !== \(\$token\['id'\] \?\? null\) && \$activeId !== \$pilotId && !\$movementOverride/);
  assert.match(command, /onlineTokenControllerIdFromRecords/);
  assert.match(command, /!\$isGm[\s\S]*?effectiveControllerId[\s\S]*?hidden/);
  assert.match(command, /max\(0\.0, min\(100\.0, is_finite\(\$x\)/);
  assert.match(command, /max\(0\.0, min\(100\.0, is_finite\(\$y\)/);
  assert.match(command, /\$result\['tokenDomain'\]/);
  assert.match(command, /'revision' => \(int\) \(\$records\[\$tokenKey\]\['revision'\] \?\? 0\) \+ \(\$positionChanged \? 1 : 0\)/);
  assert.match(command, /if \(\$positionChanged\)[\s\S]*?queueOnlineDomainUpsert/);
  const projection = online.slice(online.indexOf("if ($command === 'token.move' && !$isGm)"), online.indexOf("if (in_array($command, ['roll', 'token.roll', 'ability.use', 'ability.complex', 'ability.resolve']", online.indexOf("if ($command === 'token.move' && !$isGm)")));
  assert.match(projection, /playerApplicationStateRecord\(\$connection\)/);
  assert.match(projection, /publicPlayerState\(\$projectionState, \$identity, \[\]\)/);
  assert.match(projection, /\$result\['mapProjection'\]/);
  assert.match(projection, /applicationPlayerMoveMapProjection\(\s*\$visibleProjection/);
  assert.match(moveProjection, /'visionMask'/);
  assert.match(moveProjection, /'lights'/);
  assert.match(moveProjection, /'movementEffectZones'/);
  assert.ok(online.indexOf("$connection->commit();") < online.indexOf("$result['mapProjection']"),
    "la projection joueur doit être reconstruite depuis l’état engagé, jamais depuis l’optimisme de la requête");
  assertSharedGmCommands(online);
  assert.match(online, /'temporaryMovementAllowed' => \$temporaryMovementAllowed/);
  assert.match(online, /'controllable' => [^\n]*\(empty\(\$token\['mountedOnTokenId'\]\)\|\|\$mountedMovementAllowed\) && \$movementOwned && !\$paused[\s\S]*?\$temporaryMovementAllowed/);
  assert.match(online, /\$mountedMovementStep=!empty\(\$token\['mountedOnTokenId'\]\)\?applicationActiveAbilityMovementStep\(/);
  assert.match(online, /\$mountedMovementAllowed=empty\(\$body\['immovable'\]\)&&applicationAbilityMovementLock\(/);
  assert.match(online, /unset\(\$initiative\['movementOverrides'\],\$initiative\['roundBaseOrder'\],\$initiative\['delayedTurnIds'\],\$initiative\['previousRoundOrder'\]\)/);
  assert.match(domains, /function validApplicationMovementOverrides/);
  assert.match(domains, /\$allowed !== true/);
});

test("la santé reste publique et la politique Store admet 4.5.8, 4.5.9, 4.6.0, 4.6.1 et 4.6.2 pendant la transition", async () => {
  const [index, readme, manifestSource, workflow] = await Promise.all([
    read("api/v1/index.php"), read("README.md"), read("manifest.json"), read(".github/workflows/backend-check.yml")
  ]);
  const manifest = JSON.parse(manifestSource);
  assert.equal(manifest.announcedApplicationVersion, "4.6.2");
  assert.deepEqual(manifest.allowedApplicationVersions, ["4.5.8", "4.5.9", "4.6.0", "4.6.1", "4.6.2"]);
  assert.equal(manifest.minimumApplicationVersion, "4.5.8");
  const policy = index.slice(index.indexOf("function clientPolicy"), index.indexOf("function requireSupportedClient"));
  const enforcement = index.slice(index.indexOf("function requireSupportedClient"), index.indexOf("function databaseConnection"));
  assert.match(policy, /'enforce' => true/);
  assert.match(policy, /XAR_RELEASE_ALLOWED_CLIENT_VERSIONS/);
  assert.match(policy, /'allowedVersions' =>/);
  assert.match(policy, /'exactVersion' => count\(\$allowedVersions\) === 1/);
  assert.doesNotMatch(policy, /\$configuration\['client'\]/);
  assert.match(enforcement, /in_array\(\$provided, \$policy\['allowedVersions'\], true\)/);
  assert.doesNotMatch(enforcement, /drainingBackendSession|requestSessionToken|\$connection/);
  assert.match(enforcement, /sendJson\(426/);
  assert.doesNotMatch(enforcement, /version_compare/);
  assert.match(workflow, /php tests\/client-policy\.php/);
  assert.match(readme, /production précédente 3\.3\.4 \/ candidate 3\.3\.5 \/ future 3\.3\.6 \/ absente \/ malformée → 426 \/ 401 \/ 426 \/ 426 \/ 426/);
  assert.match(readme, /0\.15\.14 appliquait encore un comportement historique erroné/);
  assert.match(readme, /Depuis la 0\.15\.19,[\s\S]*?l’avantage conserve le plus petit d100 brut et le désavantage le plus grand/);
  assert.doesNotMatch(readme, /Le candidat 0\.15\.14 exécute toujours deux fois/);
  assert.match(readme, /interdit de remettre un MSIX plus récent que la santé publique/);
});

test("la transition demande la relève des anciennes sessions et les purge après le drainage", async () => {
  const [index, online] = await Promise.all([read("api/v1/index.php"), read("api/v1/online.php")]);
  assert.match(index, /XAR_BACKEND_SESSION_DRAIN_SECONDS = 30/);
  assert.match(index, /XAR_SESSION_BACKEND_VERSIONS = \[XAR_BACKEND_VERSION, '0\.19\.46', '0\.19\.45', '0\.19\.44'\]/);
  assert.match(index, /ALTER TABLE auth_sessions ADD COLUMN backend_version/);
  assert.match(index, /CREATE TABLE IF NOT EXISTS backend_release_state/);
  assert.match(index, /backend_release_session_drain/);
  assert.match(index, /drain_completed_at/);
  assert.match(index, /INSERT INTO auth_sessions[\s\S]*?backend_version[\s\S]*?:backend_version/);
  assert.match(index, /function synchronizeBackendRelease[\s\S]*?takeover_requested_at = UTC_TIMESTAMP\(3\)/);
  assert.match(index, /function synchronizeBackendRelease[\s\S]*?\$sessionVersions = XAR_SESSION_BACKEND_VERSIONS[\s\S]*?DELETE FROM auth_sessions WHERE backend_version NOT IN \(\$placeholders\)/);
  assert.match(index, /function backendSessionNeedsHandoff[\s\S]*?XAR_SESSION_BACKEND_VERSIONS, true/);
  assert.match(index, /ensureCurrentSchema\(\$connection\);\s+applicationResourceReceiptLedgerEnabled\(\$connection, true\);\s+applicationDirectAttackLedgerEnabled\(\$connection, true\);\s+applicationGroupedAttackLedgerEnabled\(\$connection, true\);\s+synchronizeBackendRelease\(\$connection\);/);
  assert.match(online, /backendSessionNeedsHandoff\(\$identity\)[\s\S]*?'session-takeover'[\s\S]*?'backend-update'/);
});

test("schéma et génération utilisent un chemin stable sans verrou ni nettoyage répété", async () => {
  const index = await read("api/v1/index.php");
  const schema = index.slice(index.indexOf("function ensureCurrentSchema"), index.indexOf("function backendReleaseState"));
  const release = index.slice(index.indexOf("function synchronizeBackendRelease"), index.indexOf("function readJsonBody"));
  assert.ok(
    schema.indexOf("SELECT COALESCE(MAX(version), 0)") < schema.indexOf("GET_LOCK('xar-regie-schema-v11'"),
    "la version du schéma doit être lue avant tout verrou"
  );
  assert.match(schema, /if \(\$version === XAR_DATABASE_SCHEMA_VERSION\) \{\s+return;/);
  assert.match(schema, /\$version > XAR_DATABASE_SCHEMA_VERSION[\s\S]*?future_database_schema/);
  assert.match(schema, /ALTER TABLE backend_release_state ADD COLUMN drain_completed_at/);
  assert.match(schema, /idx_auth_sessions_backend_version/);
  assert.match(schema, /WHEN backend_version = :backend_version THEN NULL/);
  assert.match(schema, /ELSE COALESCE\(drain_completed_at, activated_at\) END/);
  assert.ok(
    release.indexOf("$state['drain_completed_at'] !== null") < release.indexOf("acquireMaintenanceLock"),
    "une génération terminée doit sortir avant le verrou"
  );
  const lockIndex = release.indexOf("acquireMaintenanceLock");
  assert.ok(release.indexOf("$state = backendReleaseState($connection);", lockIndex) > lockIndex);
  assert.equal((release.match(/beginTransaction\(\)/g) ?? []).length, 2);
  assert.equal((release.match(/rollBack\(\)/g) ?? []).length, 2);
  assert.match(release, /if \(!acquireMaintenanceLock\(\$connection, 'xar-regie-backend-release'\)\)[\s\S]*?return;/);
  assert.match(release, /drain_completed_at = UTC_TIMESTAMP\(3\)/);
  assert.match(release, /drain_completed_at IS NULL/);
});

test("les maintenances opportunistes sont non bloquantes et bornées", async () => {
  const [index, domains, online] = await Promise.all([
    read("api/v1/index.php"), read("api/v1/domains.php"), read("api/v1/online.php")
  ]);
  const authentication = index.slice(index.indexOf("function cleanupAuthentication"), index.indexOf("function bootstrapFirstAccount"));
  const history = domains.slice(domains.indexOf("function cleanupApplicationDomainHistory"), domains.indexOf("function listApplicationDomainHistory"));
  const media = online.slice(online.indexOf("function onlineMediaRetentionPage"), online.indexOf("function streamOnlineMedia"));
  assert.match(index, /SELECT GET_LOCK\(:lock_name, 0\)/);
  assert.match(authentication, /acquireMaintenanceLock/);
  assert.match(authentication, /LIMIT ' \. XAR_MAINTENANCE_BATCH_SIZE/g);
  assert.equal((authentication.match(/LIMIT ' \. XAR_MAINTENANCE_BATCH_SIZE/g) ?? []).length, 5);
  assert.match(history, /acquireMaintenanceLock/);
  assert.match(history, /LIMIT ' \. XAR_DOMAIN_MAINTENANCE_BATCH_SIZE/g);
  assert.equal((history.match(/LIMIT ' \. XAR_DOMAIN_MAINTENANCE_BATCH_SIZE/g) ?? []).length, 2);
  assert.match(media, /LIMIT ' \. XAR_MEDIA_MAINTENANCE_CANDIDATES/g);
  assert.match(media, /onlineMediaRetentionPage\(\$connection, false, \$cursors\['unused'\]/);
  assert.match(media, /onlineMediaRetentionPage\(\$connection, true, \$cursors\['expired'\]/);
  assert.match(media, /mediaDomainReferenceCount\(\$connection, \$id, true, onlineMediaIsQuestImage\(\$current\)\)/);
});

test("le SSE adapte sa cadence, reprend par identifiant et désynchronise les reconnexions", async () => {
  const online = await read("api/v1/online.php");
  const stream = online.slice(online.indexOf("function streamOnlineEvents"), online.indexOf("function privateMediaDirectory"));
  assert.match(online, /function onlineEventPollDelayMicroseconds/);
  assert.match(online, /XAR_SSE_MAXIMUM_POLL_MICROSECONDS/);
  assert.match(online, /XAR_SSE_FLUSH_PADDING_BYTES = 8192/);
  assert.match(stream, /ini_set\('output_buffering', '0'\)/);
  assert.match(stream, /ini_set\('implicit_flush', '1'\)/);
  assert.match(stream, /ob_implicit_flush\(true\)/);
  assert.match(stream, /writeOnlineEvent\('presence', \[[\s\S]*?\], flush: false\);/);
  const writer = online.slice(online.indexOf("function writeOnlineEvent"), online.indexOf("function refreshOnlineConnectionRecord"));
  assert.match(writer, /if \(!\$flush\) return;/);
  assert.match(writer, /str_repeat\(' ', XAR_SSE_FLUSH_PADDING_BYTES\)/);
  assert.match(stream, /HTTP_LAST_EVENT_ID/);
  assert.match(stream, /\$_GET\['revision'\] \?\? \$_SERVER\['HTTP_LAST_EVENT_ID'\] \?\? 0/);
  assert.match(stream, /if \(\$currentRevision !== \$knownRevision\)[\s\S]*?writeOnlineEvent\('revision'/);
  assert.match(stream, /\$knownRevision = \$currentRevision;/);
  assert.match(stream, /usleep\(min\(onlineEventPollDelayMicroseconds\(\$idleChecks\), \$remainingMicroseconds\)\)/);
  assert.match(stream, /writeOnlineEvent\('heartbeat', \['at' => [^\n]+\]\);/);
  assert.match(stream, /writeOnlineEvent\('revision', \['revision' => \$knownRevision\], \$knownRevision\);/);
  assert.match(stream, /writeOnlineEvent\('reconnect', \['afterMilliseconds' => onlineEventReconnectDelayMilliseconds\(\$connectionId\)\], flush: false\);\s+exit;/);
  assert.match(online, /XAR_SSE_STREAM_LIFETIME_SECONDS = 0\.75/);
  assert.match(stream, /\$streamLifetime = XAR_SSE_STREAM_LIFETIME_SECONDS/);
  assert.match(stream, /\$idleChecks\+\+/);
  assert.match(stream, /onlineEventReconnectDelayMilliseconds\(\$connectionId\)/);
  assert.match(online, /echo 'id: ' \. max\(0, \$id\)/);
});

test("GET state évite toute projection et présence lorsque la révision est inchangée", async () => {
  const online = await read("api/v1/online.php");
  const reader = online.slice(online.indexOf("function readOnlineState"), online.indexOf("function rejectLegacyOnlineState"));
  const fastPath = reader.slice(reader.indexOf("if ($since !== null)"), reader.indexOf("$record ="));
  assert.match(online, /function requestedOnlineStateRevision/);
  assert.ok(reader.indexOf("requireIdentity($connection)") < reader.indexOf("requestedOnlineStateRevision()"));
  assert.match(fastPath, /domainClockRecord\(\$connection\)/);
  assert.match(fastPath, /'unchanged' => true/);
  assert.match(fastPath, /onlineStateRevisionIsCurrent\(\$since, \(int\) \$clock\['globalRevision'\]\)/);
  assert.match(fastPath, /'state' => null/);
  assert.doesNotMatch(fastPath, /domainApplicationStateRecord|playerApplicationStateRecord|liveOnlinePresence/);
});

test("le statut Discord MJ expose seulement configuré et activé sans renvoyer les webhooks", async () => {
  const online = await read("api/v1/online.php");
  assert.match(online, /function readOnlineDiscordStatus[\s\S]+?requireGmIdentity\(\$connection\)[\s\S]+?readOnlineSettings[\s\S]+?\['ok' => true, 'discord' => \$settings\['discord'\]\]/);
  assert.match(online, /if \(\$route === '\/api\/v1\/integrations\/discord'\)[\s\S]+?\['GET', 'HEAD', 'POST'\]/);
  assert.match(online, /'configured' => isset\(\$secrets\['discord'\]\[\$target\]\)/);
  assert.doesNotMatch(online, /\['ok' => true, 'discord' => \$secrets\['discord'\]\]/);
});

test("les lectures techniques de domaines peuvent exclure la présence sans changer le défaut", async () => {
  const domains = await read("api/v1/domains.php");
  assert.match(domains, /\$includePresence = \(string\) \(\$_GET\['presence'\] \?\? '1'\) !== '0'/);
  assert.match(domains, /if \(\$includePresence\) \$response\['presence'\] = liveOnlinePresence\(\$connection\)/);
});

test("le Compte de la Régie est une file sérialisée, pausable et sans identité matérielle", async () => {
  const [studio, index, online] = await Promise.all([
    read("api/v1/image-studio.php"),
    read("api/v1/index.php"),
    read("api/v1/online.php")
  ]);
  assert.match(studio, /function requireRegieCodexOwner/);
  assert.match(studio, /strcasecmp[\s\S]*?'Innota'/);
  assert.match(studio, /regie_codex_owner_required/);
  assert.match(studio, /\/image-studio\/regie\/status/);
  assert.match(studio, /\/image-studio\/regie\/access/);
  assert.match(studio, /\/image-studio\/regie\/worker\/heartbeat/);
  assert.match(studio, /\/image-studio\/regie\/jobs\/claim/);
  assert.match(studio, /pause refuse les nouvelles demandes et les nouvelles prises de travail/);
  assert.match(studio, /worker_lease_expires_at/);
  assert.match(studio, /XAR_IMAGE_STUDIO_WORKER_MAX_ATTEMPTS = 2/);
  assert.match(studio, /uploaded_by_account_id = :author_account_id/);
  assert.match(studio, /function assertImageStudioReferenceMediaAccess/);
  assert.match(studio, /function cleanImageStudioMultilineText/);
  assert.match(studio, /str_replace\(\["\\r\\n", "\\r"\], "\\n"/);
  assert.match(studio, /cleanImageStudioMultilineText\([\s\S]*?'invalid_prompt'/);
  assert.doesNotMatch(studio, /\$prompt = cleanText\(/);
  assert.match(studio, /own_shared_active_count/);
  assert.match(studio, /cancelled_by_author/);
  assert.match(studio, /\['xar-tsaroth\.fr', 'www\.xar-tsaroth\.fr'\]/);
  assert.match(studio, /\$sourceUrl = 'https:\/\/www\.xar-tsaroth\.fr'/);
  assert.match(index, /uq_image_studio_messages_request/);
  assert.match(index, /idx_image_studio_messages_regie_queue/);
  assert.match(index, /ENUM\('local', 'regie'\)/);
  assert.match(online, /JSON_CONTAINS\(references_json, JSON_OBJECT\('mediaId', :reference_media_id\), '\$'\)/);
  assert.doesNotMatch(`${studio}\n${index}`, /OPENAI_API_KEY|auth\.json|machine[_-]?id|device[_-]?id|hardware[_-]?id/i);
});

test("l’assistant textuel reste lié au compte Régie, répare explicitement et remonte les lacunes", async () => {
  const [assistant, studio, index, online, complex] = await Promise.all([
    read("api/v1/ability-assistant.php"),
    read("api/v1/image-studio.php"),
    read("api/v1/index.php"),
    read("api/v1/online.php"),
    read("api/v1/complex-abilities.php")
  ]);
  assert.match(assistant, /resolveSession\(\$connection, requestSessionToken\(\)\)/);
  assert.match(assistant, /\['gm', 'player'\]/);
  assert.match(assistant, /ownerPlayerId[\s\S]*?character_forbidden/);
  assert.match(assistant, /XAR_ABILITY_ASSISTANT_MAXIMUM_TURNS = 12/);
  assert.match(assistant, /XAR_ABILITY_ASSISTANT_MAXIMUM_PROMPT_BYTES = 6000/);
  assert.match(assistant, /SELECT GET_LOCK\(:lock_name, 12\)/);
  assert.match(assistant, /\$lockName = 'xar-image-generation-'/);
  assert.match(assistant, /GET_LOCK\('xar-regie-codex-access', 12\)/);
  assert.match(assistant, /client_request_id = :client_request_id LIMIT 1/);
  assert.match(assistant, /hash_equals\(\(string\) \$existing\['prompt'\], \$prompt\)/);
  assert.match(assistant, /assistant_request_mismatch/);
  assert.match(assistant, /'deduplicated' => true/);
  assert.match(assistant, /Bearer\|Basic/);
  assert.match(assistant, /api\[-_\]\?key/);
  assert.ok(assistant.includes("~https?://"));
  assert.match(assistant, /\[masqué\]/);
  assert.match(assistant, /preserveApplicationAbilityRows\(\[\$value\], \[\$existing\]\)/);
  assert.match(assistant, /\$value\['id'\] = \(string\) \$existing\['id'\]/);
  assert.match(assistant, /\$value\['completionCue'\] = normalizeApplicationAbilityCompletionCue/);
  assert.match(assistant, /applicationComplexAbilityWorkflowError/);
  assert.match(assistant, /recordAbilityAssistantGap/);
  assert.match(assistant, /\$help && \$characterId === ''/);
  assert.match(assistant, /\['answer', 'question', 'proposal', 'blocked', 'refused'\]/);
  assert.match(assistant, /assistant_draft_validation/);
  assert.match(assistant, /\$assistantStatus === 'blocked'/);
  assert.match(assistant, /requireRegieCodexOwner\(\$connection\)/);
  assert.match(assistant, /origin ENUM|origin' => 'user'/);
  assert.doesNotMatch(assistant, /privateNotes|OPENAI_API_KEY|auth\.json/i);
  assert.match(index, /worker_image_ready/);
  assert.match(index, /ability_assistant_conversations/);
  assert.match(index, /ability_assistant_messages/);
  assert.match(index, /ability_assistant_reports/);
  assert.match(studio, /recoverExpiredAbilityAssistantJobs/);
  assert.match(studio, /recoverReplacedAbilityAssistantJobs/);
  assert.match(studio, /\$jobType = 'ability-assistant'/);
  assert.match(studio, /imageGenerationAvailable/);
  assert.match(online, /handleAbilityAssistantRoute\(\$connection/);
  assert.match(complex, /complex_ability_condition_private/);
  assert.match(complex, /\$privateFacts = \['hp-percent', 'hp', 'max-hp', 'missing-hp', 'mana-percent', 'mana', 'max-mana', 'missing-mana', 'fatigue', 'stat'\]/);
});

test("la pause du Compte de la Régie ne bloque jamais les générations personnelles", async () => {
  const studio = await read("api/v1/image-studio.php");
  const localBranch = studio.match(/if \(\$executionMode === 'regie'\) \{[\s\S]*?\$stale =/u)?.[0] ?? "";
  assert.match(localBranch, /regie_codex_paused/);
  assert.match(studio, /AND execution_mode = :image_execution_mode AND status IN \('queued', 'generating'\)/);
  assert.match(studio, /WHERE :assistant_execution_mode = 'regie' AND author_account_id = :assistant_account_id/);
  assert.match(studio, /':execution_mode' => \$executionMode/);
  assert.match(studio, /\$executionMode === 'regie'[\s\S]*?Une demande utilise déjà le Compte de la Régie/);
  assert.match(studio, /Une génération personnelle est déjà en cours/);
  assert.doesNotMatch(studio, /WHERE author_account_id = :account_id AND status IN \('queued', 'generating'\)/);
});

test("le worker Régie change de poste avec un bail éphémère et clôture l’ancien processus", async () => {
  const [index, studio] = await Promise.all([read("api/v1/index.php"), read("api/v1/image-studio.php")]);
  assert.match(index, /portable_regie_worker_lease/);
  assert.match(index, /image_studio_regie_service ADD COLUMN worker_lease_id/);
  assert.match(index, /image_studio_messages ADD COLUMN worker_lease_id/);
  assert.match(studio, /function requiredImageStudioWorkerLeaseId/);
  assert.match(studio, /function recoverReplacedImageStudioRegieJobs/);
  assert.match(studio, /worker_lease_id IS NULL OR worker_lease_id <> :worker_lease_id/);
  assert.match(studio, /worker_lease_replaced/);
  assert.match(studio, /\$differentLiveWorker[\s\S]*?!\$takeover/);
  assert.match(studio, /array_key_exists\('takeover', \$payload\)/);
  assert.match(studio, /\$takeover && \$differentLiveWorker[\s\S]*?recoverReplacedImageStudioRegieJobs/);
  assert.ok((studio.match(/Ce worker a été remplacé par un autre poste\./g) ?? []).length >= 2);
  assert.ok((studio.match(/imageStudioRegieServiceRecord\(\$connection, true\)/g) ?? []).length >= 4);
  assert.match(studio, /AND worker_account_id = :account_id AND worker_lease_id = :worker_lease_id/);
  assert.match(studio, /hash_equals\(\$workerLeaseId, \(string\) \(\$message\['worker_lease_id'\]/);
  assert.doesNotMatch(`${index}\n${studio}`, /machine[_-]?id|device[_-]?id|hardware[_-]?id/i);
});

test("la commande ping accepte le MJ et le distingue visuellement des joueurs", async () => {
  const [online, domains] = await Promise.all([read("api/v1/online.php"), read("api/v1/domains.php")]);
  assertSharedGmCommands(online);
  assert.match(online, /'author' => \$isGm \? 'MJ'/);
  assert.match(online, /'color' => \$isGm \? '#ffd782' : '#8d72cb'/);
  assert.match(online, /\$requestId = trim/);
  assert.match(online, /\$entry\['requestId'\][\s\S]*?\$entry\['accountId'\]/);
  assert.match(online, /\$result\['deduplicated'\] = true/);
  assert.match(online, /'expiresAt' => \$now \+ 30_000/);
  assert.match(online, /array_slice\(\$receipts, -256\)/);
  assert.match(domains, /\$payload\['pingReceipts'\][\s\S]*?256/);
});

test("le studio sépare les secrets Codex, les propriétaires et l’audit administrateur", async () => {
  const [studio, online, index] = await Promise.all([
    read("api/v1/image-studio.php"), read("api/v1/online.php"), read("api/v1/index.php")
  ]);
  assert.match(studio, /xar_studio_session/);
  assert.match(studio, /Path=\/api\/v1\/image-studio/);
  assert.match(studio, /limitedGallerySession/);
  assert.match(studio, /conversation_forbidden/);
  assert.match(studio, /message_forbidden/);
  assert.match(studio, /media_forbidden/);
  assert.match(studio, /function imageStudioMediaUsedByCatalog/);
  assert.match(studio, /\$catalogued \|\| imageStudioMediaUsedByCurrentDomain/);
  assert.match(studio, /historyRetainedForAdministrator/);
  assert.match(studio, /owner_hidden_at/);
  assert.match(studio, /generation_already_active/);
  assert.match(studio, /INTERVAL 30 MINUTE/);
  assert.match(studio, /qualityRequested[^\n]+high/);
  assert.match(studio, /qualityApplied[^\n]+null/);
  assert.match(studio, /media_content_type/);
  assert.match(studio, /XAR_IMAGE_STUDIO_MAX_REFERENCES = 5/);
  assert.match(studio, /'subjectId' => 'site-' \. \$characterId/);
  assert.match(studio, /function xarTsarothReferenceViewRank/);
  assert.match(studio, /str_contains\(\$file, '_front'\)[\s\S]*?return 0/);
  assert.match(studio, /usort\(\$files,[\s\S]*?xarTsarothReferenceViewRank/);
  assert.match(studio, /\$traits\[\] = 'Sans casque'/);
  assert.match(studio, /\$traits\[\] = 'Sans armes'/);
  assert.match(studio, /\$traits\[\] = 'Avec armes'/);
  assert.equal((studio.match(/\['eiko(?:-perso)?', 'Eiko'/g) ?? []).length, 1);
  assert.doesNotMatch(studio, /OPENAI_API_KEY|auth\.json|ChatGPT.*token|codex.*token/i);
  assert.match(online, /imageStudioMediaOwner/);
  assert.match(online, /assertImageStudioMediaAccess/);
  assert.match(index, /routeRequiresSupportedClient\(\$route\)/);
  assert.match(index, /function routeRequiresSupportedClient[\s\S]*?str_starts_with\(\$route, '\/api\/v1\/image-studio'\)[\s\S]*?return false/);
});

test("effacer une génération reste réversible et protège son média masqué", async () => {
  const [studio, online, page] = await Promise.all([
    read("api/v1/image-studio.php"), read("api/v1/online.php"), read("studio.php")
  ]);
  const hiding = studio.slice(
    studio.indexOf("function hideImageStudioMessage"),
    studio.indexOf("function listImageStudioGallery")
  );
  const referenceCounting = online.slice(
    online.indexOf("function mediaDomainReferenceCount"),
    online.indexOf("function cleanupExpiredMediaRetention")
  );
  assert.match(hiding, /owner_hidden_at = COALESCE/);
  assert.match(hiding, /'historyRetainedForAdministrator' => true/);
  assert.match(hiding, /'mediaRetained' => true/);
  assert.match(hiding, /'mediaScheduledForDeletion' => false/);
  assert.doesNotMatch(hiding, /UPDATE media_objects SET pending_delete_at/);
  assert.match(referenceCounting, /SELECT COUNT\(\*\) FROM image_studio_messages/);
  assert.match(referenceCounting, /WHERE media_id = :media_id/);
  assert.doesNotMatch(referenceCounting, /owner_hidden_at IS NULL/);
  assert.match(page, /id="deleteConversationDialog"/);
  assert.match(page, /Supprimer définitivement cette discussion/);
});

test("la galerie web reste MJ, privée et explicite sur la conservation", async () => {
  const [page, rules, privacy] = await Promise.all([read("studio.php"), read(".htaccess"), read("confidentialite.html")]);
  const scriptStart = page.indexOf("\n", page.indexOf("<script nonce")) + 1;
  const clientScript = page.slice(scriptStart, page.indexOf("</script>", scriptStart));
  assert.match(rules, /\^studio\/\?\$/);
  assert.match(page, /Content-Security-Policy/);
  assert.match(page, /form-action 'none'/);
  assert.match(page, /Connexion MJ/);
  assert.match(page, /scope=all/);
  assert.match(page, /journal restera accessible à l’administrateur/);
  assert.match(page, /id="removeDialog"/);
  assert.match(page, /Fermer l’aperçu/);
  assert.match(page, /id="deleteConversationDialog"/);
  assert.match(page, /id="deleteMessageDialog"/);
  assert.match(page, /id="deletePublishedMediaDialog"/);
  assert.match(page, /id="publishedButton"[^>]*>Médias publiés/);
  assert.match(page, /Supprimer définitivement/);
  assert.match(page, /method: "DELETE"/);
  assert.match(page, /new Map\(\[\["image\/jpeg", "jpg"\], \["image\/webp", "webp"\]\]\)/);
  assert.doesNotMatch(page, /\balert\s*\(|\bconfirm\s*\(/);
  assert.ok(clientScript.length > 1000);
  assert.doesNotThrow(() => new Function(clientScript));
  assert.match(privacy, /Studio d’images/);
  assert.match(privacy, /aucun jeton Codex/);
  assert.match(privacy, /30 jours/);
});

test("l’administrateur peut effacer définitivement une discussion inactive", async () => {
  const [studio, online] = await Promise.all([read("api/v1/image-studio.php"), read("api/v1/online.php")]);
  const administrativeIdentity = studio.slice(
    studio.indexOf("function requireImageStudioAdministratorIdentity"),
    studio.indexOf("function imageStudioPublicIdentity")
  );
  const deletion = studio.slice(
    studio.indexOf("function permanentlyDeleteImageStudioConversation"),
    studio.indexOf("function normalizedImageStudioReferences")
  );
  assert.match(administrativeIdentity, /can_administrate/);
  assert.match(administrativeIdentity, /administrator_required/);
  assert.match(deletion, /requireImageStudioAdministratorIdentity/);
  assert.match(deletion, /status IN \('queued', 'generating'\)/);
  assert.match(deletion, /conversation_generation_active/);
  assert.match(deletion, /SET parent_message_id = NULL/);
  assert.match(deletion, /DELETE FROM image_studio_messages/);
  assert.match(deletion, /DELETE FROM image_studio_conversations/);
  assert.match(deletion, /historyRetainedForAdministrator' => false/);
  assert.match(deletion, /scheduleUnusedOnlineMediaDeletion/);
  const retirement = online.slice(online.indexOf("function scheduleUnusedOnlineMediaDeletion"), online.indexOf("function onlineMediaVisibleInPlayerState"));
  assert.match(retirement, /domainClockRecord\(\$connection, true\)/);
  assert.match(retirement, /mediaRecord\(\$connection, \$id, true, includeQuestImage: \$identity === null\)/);
  assert.match(retirement, /mediaDomainReferenceCount/);
  assert.match(online, /SELECT COUNT\(\*\) FROM image_reference_catalog WHERE media_id = :media_id AND active = 1/);
  assert.match(online, /SELECT COUNT\(\*\) FROM quest_book_media_refs WHERE media_id = :media_id/);
  assert.match(studio, /requireMethod\(\$method, \['PATCH', 'DELETE'\]\)/);
});

test("le site de la Régie centralise les suppressions définitives unitaires", async () => {
  const [studio, page] = await Promise.all([read("api/v1/image-studio.php"), read("studio.php")]);
  const messageDeletion = studio.slice(
    studio.indexOf("function permanentlyDeleteImageStudioMessage"),
    studio.indexOf("function normalizedImageStudioReferences")
  );
  const publishedDeletion = studio.slice(
    studio.indexOf("function permanentlyDeleteImageStudioPublishedMedia"),
    studio.indexOf("function imageStudioMediaOwner")
  );
  assert.match(messageDeletion, /requireImageStudioAdministratorIdentity/);
  assert.match(messageDeletion, /status NOT IN \('queued', 'generating'\)/);
  assert.match(messageDeletion, /DELETE FROM image_studio_messages WHERE id = :id/);
  assert.match(messageDeletion, /scheduleUnusedOnlineMediaDeletion\(\$connection, \$mediaId, true\)/);
  assert.match(messageDeletion, /historyRetainedForAdministrator' => false/);
  assert.match(publishedDeletion, /requireImageStudioAdministratorIdentity/);
  assert.match(publishedDeletion, /scheduleUnusedOnlineMediaDeletion\(\$connection, \$id, true\)/);
  assert.match(publishedDeletion, /\$result === 'referenced'/);
  assert.match(studio, /messages\/\(\[A-Za-z0-9_-\]\{24\}\)\/permanent/);
  assert.match(studio, /published-media\/\(\[A-Za-z0-9_-\]\{24\}\)/);
  assert.match(page, /\/messages\/\$\{encodeURIComponent\(item\.id\)\}\/permanent/);
  assert.match(page, /\/published-media\/\$\{encodeURIComponent\(item\.mediaId\)\}/);
});

test("l’ancien état global est en lecture seule et les commandes sont ciblées", async () => {
  const online = await read("api/v1/online.php");
  const command = online.slice(online.indexOf("function commandOnlineState"), online.indexOf("function openOnlineConnection"));
  assert.match(online, /domain_client_required/);
  assert.doesNotMatch(command, /applicationStateRecord|domainApplicationStateRecord|writeDomainsFromStateInTransaction/);
  assert.match(command, /onlineTokenDomainKey/);
  assert.match(command, /applicationCharacterTokenDomainRecords/);
  assert.match(command, /persistDomainChangesInTransaction/);
  const administrativeDeletion = command.slice(
    command.indexOf("$command === 'admin.character.delete'"),
    command.indexOf("$result['character']", command.indexOf("$command === 'admin.character.delete'")) + 500
  );
  assert.match(administrativeDeletion, /applicationCharacterTokenDomainRecords/);
  assert.match(administrativeDeletion, /token-index:/);
  assert.match(administrativeDeletion, /initiative:/);
  assert.match(administrativeDeletion, /presentation:/);
  assert.match(administrativeDeletion, /detached-combat/);
  assert.match(administrativeDeletion, /actionTimerTombstones/);
  assert.match(administrativeDeletion, /character_owner_changed/);
  assert.match(command, /\$command === 'character\.delete' && !\$isGm/);
  assert.match(command, /\$ownerPlayerId = \$selfDelete[\s\S]*?\? \$accountId/);
  assertSharedGmCommands(command);
  assert.match(command, /player_mode_required/);
  const timerDelete = command.slice(command.indexOf("$command === 'timer.update'"), command.indexOf("$command === 'character.delete'"));
  assert.match(timerDelete, /actionTimerTombstones/);
  assert.match(timerDelete, /deletedTimerId/);
});

test("les PV et le mana d’un token sont ajustés atomiquement sans élargir les données publiques", async () => {
  const [online, domains] = await Promise.all([read("api/v1/online.php"), read("api/v1/domains.php")]);
  const command = online.slice(online.indexOf("$command === 'token.resource.adjust'"), online.indexOf("$command === 'ping'"));
  const request = online.slice(online.indexOf("function onlineAdjustTokenResource("), online.indexOf("function applyOnlineTokenResourceAdjustment("));
  const adjustment = online.slice(online.indexOf("function applyOnlineTokenResourceAdjustment"), online.indexOf("function onlineAppendAppliedDamageAction"));
  assert.match(request, /\$isGm \? trim\(\(string\) \(\$arguments\['sceneId'\]/);
  assert.match(adjustment, /onlineTokenControllerIdFromRecords/);
  assert.match(adjustment, /\$characterIdFallback !== null/);
  assert.match(adjustment, /resource_target_changed/);
  assert.match(adjustment, /resource_character_missing/);
  assert.match(adjustment, /\!\$isGm && \(\$effectiveControllerId/);
  assert.match(adjustment, /\(\$token\['hidden'\] \?\? false\) === true/);
  assert.match(adjustment, /\$minimum = \$resource === 'hp' \? -1000000000 : 0[\s\S]*?\$current = max\(\$minimum, min\(\$maximum, \$previous \+ \$requestedDelta\)\)/);
  assert.match(adjustment, /\$resourceRepaired = \$storedResource != \$previous/);
  assert.match(adjustment, /\$resourceChanged = \$appliedDelta != 0 \|\| \$resourceRepaired/);
  assert.match(adjustment, /!\$resourceChanged && !\$allowNoopAtLimit/);
  assert.match(adjustment, /\$pulse = \$appliedDelta != 0 \? \[/);
  assert.match(adjustment, /if \(\$resourceChanged\) \{/);
  assert.match(adjustment, /applicationCharacterTokenDomainRecords\(\$connection, \$characterId\)/);
  assert.match(adjustment, /queueOnlineDomainUpsert\(\$pending, \$records, \$characterKey, \$character\)/);
  assert.match(adjustment, /'resourcePulse' => \$targetPulse/);
  assert.match(adjustment, /'characterId' => is_array\(\$character\) \? \$characterId : ''/);
  assert.match(request, /invalid_resource_request/);
  assert.match(request, /resource_receipt_forbidden/);
  assert.match(request, /XAR_RESOURCE_RECEIPT_TTL_MILLISECONDS/);
  assert.match(request, /count\(\$resourceReceipts\) >= XAR_RESOURCE_RECEIPT_MAXIMUM/);
  assert.match(request, /\$receiptActionIndex = findEntryIndex/);
  assert.match(request, /validOnlineRollFormula\(\$formula\)/);
  assert.match(request, /onlineRollFormula\(\$formula\)/);
  assert.match(request, /substr\(\(string\) \$rolled\['breakdown'\], 0, 500\)/);
  assert.match(request, /'operation' => \$operation/);
  assert.match(command, /\$command === 'action\.undo'/);
  assert.match(command, /action_already_undone/);
  assert.match(command, /applyOnlineTokenResourceAdjustment[\s\S]*?-\$originalDelta/);
  assert.match(command, /combatUndoRestoreManualImpactBleeding\(\$activity, \$operation\)/);
  assert.match(request, /if \(!\$isGm\) unset\(\$result\['action'\]\['operation'\]\['impactBleeding'\]\)/);
  assert.match(online, /'resourcePulse'/);
  assert.match(online, /array_key_exists\('notes', \$token\)/);
  assert.match(domains, /array_key_exists\('resourcePulse', \$payload\)/);
  assert.match(domains, /\['hp', 'mana'\]/);
  assert.match(domains, /XAR_RESOURCE_RECEIPT_MAXIMUM = 1024/);
  assert.match(domains, /resourceReceipts'\] \?\? \[\], XAR_RESOURCE_RECEIPT_MAXIMUM/);
});

test("une ancienne restauration complète ne peut plus remettre une fiche joueur à zéro", async () => {
  const online = await read("api/v1/online.php");
  const patch = online.slice(online.indexOf("$command === 'character.patch'"), online.indexOf("$command === 'token.move'"));
  assert.match(online, /function legacyWholePlayerCharacterPatch/);
  assert.match(online, /function playerCharacterPatchChangesCurrent/);
  assert.match(patch, /legacyWholePlayerCharacterPatch\(\$patch\)/);
  assert.match(patch, /stale_full_character_patch/);
  assert.match(patch, /if \(!\$legacyWholePatch && !\$resourceImport\)[\s\S]*?playerCharacterPatch/);
});

test("un patch partiel conserve les autres ressources, stats et valeurs de fatigue", async () => {
  const online = await read("api/v1/online.php");
  const patcher = online.slice(online.indexOf("function playerCharacterPatch"), online.indexOf("function legacyWholePlayerCharacterPatch"));
  assert.match(patcher, /in_array\(\$key, \['resources', 'stats', 'temporaryStats', 'fatigue'\], true\)/);
  assert.match(patcher, /array_replace\(\$nestedCurrent, \$nestedPatch\)/);
});

test("le rapprochement automatique utilise seulement les rattachements historiques déclarés", async () => {
  const online = await read("api/v1/online.php");
  const command = online.slice(online.indexOf("function commandOnlineState"), online.indexOf("function openOnlineConnection"));
  const ensurePlayer = command.slice(command.indexOf("$command === 'ensure-player'"), command.indexOf("$command === 'preferences.update'"));
  assert.match(online, /function onlineDeclaredLegacyOwnerAliases/);
  assert.doesNotMatch(online, /function (?:rosterAliases|rosterRepairAliases|rosterLegacyIdForAlias)\b/);
  assert.match(online, /function rosterMigrationCandidateIndex/);
  assert.match(online, /function onlineIdentityLegacyOwnerId/);
  assert.match(online, /function onlineRosterOwnershipProposals/);
  const candidate = online.slice(online.indexOf("function rosterMigrationCandidateIndex"), online.indexOf("function onlineRosterOwnershipRepairVersion"));
  assert.match(candidate, /onlineDeclaredLegacyOwnerAliases\(\)/);
  assert.match(candidate, /isset\(\$declaredOwnerIds\[\$id\]\)/);
  assert.doesNotMatch(candidate, /\$accountAlreadyPresent/);
  assert.doesNotMatch(candidate, /\$player\['name'\]|matchesUniqueName/);
  const identityOwner = online.slice(online.indexOf("function onlineIdentityLegacyOwnerId"), online.indexOf("function onlineRosterOwnershipProposals"));
  assert.doesNotMatch(identityOwner, /characterNameOwners|in_array\(\$name, \$aliases/);
  const declaredAssignments = online.slice(online.indexOf("function onlineDeclaredCharacterAssignmentAnalysis"), online.indexOf("function onlinePendingDomainPayload"));
  assert.match(declaredAssignments, /\['aliases' => \['gohachu', 'gohachu forgefer'\], 'accountAlias' => 'hohachu'\]/);
  assert.match(declaredAssignments, /foreach \(\$declaration\['aliases'\] as \$characterAlias\)[\s\S]*?\$characterKeys = array_merge\(\$characterKeys/);
  assert.match(declaredAssignments, /if \(count\(\$characterKeys\) !== 1\)[\s\S]*?\$ambiguous\+\+/);
  assert.match(online, /count\(\$candidates\) === 1/);
  const reader = online.slice(online.indexOf("function readOnlineState"), online.indexOf("function rejectLegacyOnlineState"));
  assert.match(reader, /repairOnlineRosterOwnershipsOnRead\(\$connection, \$identity\)[\s\S]*?requestedOnlineStateRevision/);
  const repair = online.slice(online.indexOf("function repairOnlineRosterOwnershipsOnRead"), online.indexOf("function cleanPlayerCharacter"));
  assert.match(repair, /SELECT id, username, display_name FROM accounts WHERE revoked_at IS NULL ORDER BY id/);
  assert.match(online, /onlineIdentityLegacyOwnerId\(\$records, \$accountId, \$candidateIdentity\)/);
  assert.match(repair, /onlineRosterOwnershipProposals\(\$records, \$accounts\)/);
  assert.match(repair, /_ownershipRepairVersion/);
  assert.match(repair, /_ownershipRepairAppliedAccounts/);
  assert.match(repair, /_ownershipRepairAppliedCharacters/);
  assert.match(repair, /_ownershipRepairAppliedTokens/);
  assert.match(repair, /_ownershipRepairDeclaredTokensIncorrect/);
  assert.match(repair, /_ownershipRepairUnassignedCharacters/);
  assert.match(online, /function onlineDeclaredCharacterAssignments/);
  assert.match(online, /function onlineRetainedRosterOnlyPlayerCount/);
  const rosterOnlyCounter = online.slice(online.indexOf("function onlineRetainedRosterOnlyPlayerCount"), online.indexOf("function onlineUnassignedCharacterCountAfterRepair"));
  assert.doesNotMatch(rosterOnlyCounter, /unset\(|array_splice|\$roster\[[^\]]+\]\s*=/);
  assert.match(repair, /_ownershipRepairRemovedRosterGhosts/);
  assert.match(repair, /_ownershipRepairRetainedRosterOnlyPlayers/);
  assert.match(online, /'retainedRosterOnlyPlayers' =>/);
  assert.match(repair, /_ownershipRepairDuplicateActiveAccountDisplays/);
  assert.match(online, /\['aliases' => \['vraska'\], 'accountAlias' => 'ada'\]/);
  assert.match(online, /\['aliases' => \['kokaku'\], 'accountAlias' => 'goldark'\]/);
  assert.match(online, /\['aliases' => \['inho'\], 'accountAlias' => 'innota'\]/);
  assert.match(repair, /queueOnlineDeclaredCharacterAssignments/);
  assert.doesNotMatch(online.slice(online.indexOf("function onlineRosterOwnershipProposals"), online.indexOf("function queueOnlinePlayerOwnershipRepair")), /characterCounts\[\$accountId\].*continue/);
  assert.match(repair, /elseif \(\$pendingIndex >= 0\)/);
  assert.match(repair, /\$players\[\] = \[/);
  assert.match(online, /count\(\$claims\[\(string\) \$proposal\['oldId'\]\] \?\? \[\]\) !== 1/);
  assert.match(online, /isset\(\$accountIds\[\$oldId\]\)/);
  assert.match(repair, /foreach \(\$proposals as \$accountId => \$proposal\)/);
  assert.match(repair, /queueOnlinePlayerOwnershipRepair/);
  assert.match(repair, /persistDomainChangesInTransaction/);
  assert.match(ensurePlayer, /\$accountIndex = findEntryIndex\(\$players, \$accountId\)/);
  assert.match(ensurePlayer, /SELECT id, username, display_name FROM accounts WHERE revoked_at IS NULL ORDER BY id/);
  assert.match(ensurePlayer, /\$ownershipProposals = onlineRosterOwnershipProposals\(\$records, \$activeAccounts\)/);
  assert.match(ensurePlayer, /\$proposedOldId = trim\([\s\S]*?\$ownershipProposals\[\$accountId\]\['oldId'\]/);
  assert.match(ensurePlayer, /\$pendingIndex = \$proposedOldId !== '' \? findEntryIndex\(\$players, \$proposedOldId\) : -1/);
  assert.doesNotMatch(ensurePlayer, /rosterMigrationCandidateIndex\(/);
  assert.match(ensurePlayer, /\$accountCharacters !== 0 \|\| \$candidateCharacters === 0/);
  assert.match(ensurePlayer, /\$rosterChanged = false/);
  assert.match(ensurePlayer, /if \(\$pendingIndex >= 0\)[\s\S]*?array_splice\(\$players, \$pendingIndex, 1\)/);
  assert.match(ensurePlayer, /\$oldId[\s\S]*?\$payload\['ownerPlayerId'\] = \$accountId/);
  assert.match(ensurePlayer, /str_starts_with\(\$key, 'presentation:'\) \|\| \$key === 'detached-combat'/);
  assert.match(ensurePlayer, /\$activity\['actionTimers'\]\[\$index\]\['ownerPlayerId'\] = \$accountId/);
  const index = await read("api/v1/index.php");
  const health = index.slice(index.indexOf("if ($route === '/api/v1/health')"), index.indexOf("try {", index.indexOf("if ($route === '/api/v1/health')") + 20));
  assert.match(index, /repairOnlineRosterOwnershipsOnRead\(\$connection, \[\]\)/);
  assert.match(index, /'ownershipRepair' => onlineRosterOwnershipRepairStatus\(\$connection\)/);
});

test("SSE et vue joueur évitent la reconstruction de toutes les scènes", async () => {
  const [online, domains] = await Promise.all([read("api/v1/online.php"), read("api/v1/domains.php")]);
  const events = online.slice(online.indexOf("function onlineEvents"), online.indexOf("function privateMediaDirectory"));
  assert.doesNotMatch(events, /domainApplicationStateRecord|domainsToApplicationState/);
  assert.match(events, /global_revision FROM application_domain_clock/);
  assert.match(domains, /function playerApplicationStateRecord/);
  assert.match(domains, /\$hasActiveScene \? \[\$sceneId\] : \[\]/);
});

test("les vues administratives chargent les personnages sans reconstruire l’état global", async () => {
  const domains = await read("api/v1/domains.php");
  const reader = domains.slice(domains.indexOf("function readApplicationDomains"), domains.indexOf("function patchApplicationDomains"));
  assert.match(domains, /function applicationDomainRecordsByPrefix/);
  assert.match(domains, /'character:'/);
  assert.match(reader, /applicationDomainRecordsByPrefix\(\$connection, \$prefix\)/);
  assert.match(reader, /invalid_domain_selection/);
  assert.match(reader, /applicationDomainReadRequiresReset\(\$since, \$clock\['globalRevision'\]\)/);
});

test("les secrets ont une clé indépendante et les médias une rétention", async () => {
  const [online, domains, index] = await Promise.all([read("api/v1/online.php"), read("api/v1/domains.php"), read("api/v1/index.php")]);
  assert.match(online, /settingsEncryptionKey/);
  assert.match(online, /previousSettingsEncryptionKeys/);
  assert.match(online, /settings_encryption_key_required/);
  assert.match(online, /function createPrivateSettingsEncryptionKey/);
  assert.match(online, /settings-encryption\.key/);
  assert.match(online, /random_bytes\(32\)/);
  assert.match(online, /chmod\(\$path, 0600\)/);
  assert.match(online, /str_starts_with\(\$privatePrefix, \$documentPrefix\)/);
  assert.match(online, /XAR_REGIE_SETTINGS_ENCRYPTION_KEY/);
  assert.match(index, /pending_delete_at/);
  assert.match(online, /maximumRetainedBytes/);
  assert.match(online, /xar-regie-media-quota/);
  assert.match(online, /storedMediaMatchesContentType/);
  assert.match(online, /media_signature_mismatch/);
  assert.match(online, /media_upload_incomplete/);
  assert.match(online, /XAR_ABILITY_SOUND_MAXIMUM_UPLOAD_BYTES = 500 \* 1024/);
  assert.match(online, /XAR_ABILITY_SOUND_MAXIMUM_UPLOAD_DURATION_MILLISECONDS = 5000/);
  assert.match(online, /storedAbilitySoundDurationMilliseconds/);
  assert.match(online, /ability_sound_too_long/);
  assert.match(online, /\/api\/v1\/ability-sounds/);
  assert.match(online, /INSERT INTO ability_sound_assets/);
  assert.match(domains, /assertApplicationAbilitySoundAssets/);
  assert.match(domains, /ability_sound_metadata_mismatch/);
  assert.match(online, /\$size !== \$declared/);
  assert.match(online, /getimagesize/);
  assert.match(online, /\$record\['pending_delete_at'\] !== null/);
  assert.match(domains, /INTERVAL 30 DAY/);
  assert.match(domains, /reactivateDomainMedia/);
  assert.match(domains, /validApplicationDomainIdentifierList/);
  assert.match(domains, /invalid_scene_index_domain/);
  assert.match(domains, /invalid_roster_domain/);
});

test("les domaines bornent aussi les structures imbriquées et les registres secondaires", async () => {
  const [domains, online] = await Promise.all([read("api/v1/domains.php"), read("api/v1/online.php")]);
  assert.match(domains, /validApplicationDomainShape\(\$payload\)/);
  assert.match(domains, /playerPreferences[^\n]+1000/);
  assert.match(domains, /playerTombstones[^\n]+2000/);
  assert.match(domains, /characterTombstones[^\n]+2000/);
  assert.match(domains, /validApplicationCharacterDomain\(\$payload\)/);
  assert.match(domains, /function validApplicationTokenDomain/);
  assert.match(domains, /function validApplicationRollDomain/);
  assert.match(domains, /validApplicationRollList\(\$payload\['rolls'\]/);
  assert.match(domains, /validApplicationTokenList\(\$payload\['tokenLibrary'\]/);
  assert.match(domains, /validApplicationTokenDomain\(\$payload\)/);
  assert.match(domains, /function validApplicationMediaFolders/);
  assert.match(domains, /function validApplicationAudioTracks/);
  assert.match(domains, /\$folderId === null \|\| \$folderId === ''/);
  assert.match(domains, /\(\$folderChannels\[\(string\) \$folderId\] \?\? null\) !== \$channel/);
  assert.match(domains, /array_key_exists\('resourcePulse', \$payload\) && \$payload\['resourcePulse'\] !== null/);
  assert.match(domains, /\$payload\['map'\]\['tokens'\][^\n]+2000/);
  assert.match(online, /\$current\['characterSchemaVersion'\] = 10/);
  assert.match(online, /normalizeOnlineAbilities/);
  assert.match(online, /'hitThreshold'/);
  assert.match(online, /\['stat', 'hit'\]/);
  assert.match(online, /\$formula = '1d100';/);
  assert.match(online, /classifyOnlineD100Outcome\(\$rolled\['rawD100'\]/);
  assert.match(online, /\[1, 11, 22, 33, 44\]/);
  assert.match(online, /\[66, 77, 88, 99, 100\]/);
  assert.doesNotMatch(online, /\[10, 66, 77, 88, 99\]/);
  assert.match(online, /function onlineRollFormulaWithMode/);
  assert.match(online, /normalizeOnlineRollMode/);
  assert.match(online, /selectOnlineRollAttemptIndex/);
  assert.doesNotMatch(online, /onlineOutcomeDesirability/);
  assert.match(online, /'attempts'/);
  assert.match(domains, /\['normal', 'advantage', 'disadvantage'\]/);
  assert.match(domains, /'bonuses' => 1000/);
  assert.match(domains, /'penalties' => 1000/);
  assert.doesNotMatch(online, /\$formula = '1d100' \. \(\$value/);
  assert.match(online, /tryPostOnlineDiscordText/);
  assert.match(online, /\['roll', 'token\.roll'\]/);
  assert.match(domains, /validApplicationAbilities/);
  assert.match(domains, /'hitThreshold'/);
  assert.doesNotMatch(online, /'characterSchema', 'characterSchemaVersion',/);
  assert.match(online, /player_limit/);
  assert.match(online, /character_limit/);
  assert.match(online, /timer_limit/);
});

test("la projection joueur garde les monstres privés et partage les détails uniquement après révélation MJ", async () => {
  const online = await read("api/v1/online.php");
  const projection = online.slice(online.indexOf("function publicPlayerState"), online.indexOf("function readOnlineState"));
  assert.match(projection, /\$effectiveControllerId = onlineEffectiveTokenControllerId/);
  assert.match(projection, /\$allied = \$effectiveControllerId !== ''/);
  assert.match(projection, /\$conditions = normalizeOnlineConditions\(\$token\['conditions'\]/);
  assert.match(projection, /\$conditions = applicationUnsuppressedConditions\(\$resistanceTargetForToken\(\$token\), \$conditions\)/);
  assert.match(projection, /if \(\$owned && !\$streamPov\) \{\s*if \(isset\(\$token\['elementalResistances'\]\)\)[\s\S]*?\$visible\['elementalResistanceOverrides'\] = \$overrides/);
  assert.match(projection, /'conditions' => \$conditions,\s*'condition' => implode\(', ', \$conditions\)/);
  assert.match(projection, /\$notesVisible = \$allied \|\|/);
  assert.match(projection, /\$details = \$allied \|\| \(\$token\['revealDetailsToPlayers'\] \?\? false\) === true/);
  assert.match(projection, /if \(\$details\) \{[\s\S]*?foreach \(\['hp', 'maxHp', 'mana', 'maxMana'/);
  assert.match(projection, /if \(!\$details\) unset\(\$visible\['visionDistance'\], \$visible\['darkVision'\]\)/);
  assert.match(projection, /'publicHealth' => onlineHealthState/);
  assert.doesNotMatch(projection, /\$details = true/);
  assert.match(projection, /if \(\$notesVisible && array_key_exists\('notes'/);
  assert.match(projection, /'bonuses', 'penalties'/);
  assert.match(projection, /'activeCharacterId'/);
  const preferences = online.slice(online.indexOf("\$command === 'preferences.update'"), online.indexOf("\$command === 'character.create'"));
  assert.match(preferences, /character_forbidden/);
  assert.match(preferences, /activeCharacterId/);
});

test("les capacités migrées résolvent aussi les collisions de suffixes existants", async () => {
  const online = await read("api/v1/online.php");
  const abilities = online.slice(online.indexOf("function normalizeOnlineAbilities"), online.indexOf("function normalizeOnlineD100Difficulty"));
  assert.match(abilities, /\$baseId\s*=/);
  assert.match(abilities, /for \(\$suffix = \(int\) \$index \+ 1; isset\(\$seen\[\$id\]\); \$suffix \+= 1\)/);
  assert.match(abilities, /120 - strlen\(\$suffixText\)/);
  const linked = online.slice(online.indexOf("function normalizeOnlineLinkedTokens"), online.indexOf("function migrateOnlineCombatCharacterPayload"));
  assert.match(linked, /array_slice\(\$value, 0, 200\)/);
  assert.match(linked, /for \(\$suffix = \(int\) \$index \+ 1; isset\(\$seen\[\$id\]\); \$suffix \+= 1\)/);
  assert.match(linked, /120 - strlen\(\$suffixText\)/);
  assert.match(linked, /normalizePersistedImageReference/);
  assert.match(online, /\$current\[\$key\] = normalizeOnlineLinkedTokens\(\$patch\[\$key\]\)/);
});

test("la projection joueur borne les événements éphémères à la scène visible", async () => {
  const online = await read("api/v1/online.php");
  const projection = online.slice(online.indexOf("function publicPlayerState"), online.indexOf("function readOnlineState"));
  assert.match(projection, /\$visibleSceneId/);
  assert.match(projection, /\$visibleLayerId\s*=\s*onlineTokenLayerId\(\[\], is_array\(\$map\) \? \$map : \[\]\)/);
  assert.match(projection, /onlineMapRollVisible\(\$roll, \$visibleSceneId, \$visibleLayerId, \$visibleAttackTokenIds\)/);
  assert.match(projection, /onlinePersistedLayerId\(\$mapAttack\)\s*!==\s*\$visibleLayerId/);
  assert.match(projection, /onlinePersistedLayerId\(\$attack\)\s*!==\s*\$visibleLayerId/);
  const timers = projection.slice(projection.indexOf("$visibleActionTimers"), projection.indexOf("$visibleMapPings"));
  const pingsStart = projection.indexOf("$visibleMapPings");
  const pings = projection.slice(pingsStart, projection.indexOf("return [", pingsStart));
  assert.match(timers, /\$timer\['sceneId'\][\s\S]*?\$visibleSceneId/);
  assert.match(timers, /'ownedByYou'\s*=>\s*\$owned/);
  assert.match(pings, /\$ping\['sceneId'\][\s\S]*?\$visibleSceneId/);
  assert.match(pings, /\$ping\['expiresAt'\]/);
  assert.match(projection, /'actionTimers'\s*=>\s*\$visibleActionTimers/);
  assert.match(projection, /'mapPings'\s*=>\s*\$visibleMapPings/);
});

test("les jets et attaques de carte conservent leur niveau de création", async () => {
  const [onlineAdapter, casting, domains] = await Promise.all([
    read("api/v1/online.php"),
    read("api/v1/ability-casting.php"),
    read("api/v1/domains.php")
  ]);
  const online=onlineAdapter+await read("api/v1/targeted-attack-authority.php");
  const visibility = online.slice(online.indexOf("function onlinePersistedLayerId"), online.indexOf("function requireIdentity"));
  assert.match(visibility, /array_key_exists\('layerId', \$value\)[\s\S]*?return 'ground'/);
  assert.match(visibility, /\$eventLayerId !== \$activeLayerId/);
  assert.match(online, /\$attackLayerId\s*=\s*onlineTokenLayerId\(\$source, \$map\)/);
  assert.match(online, /'sceneId' => \$sceneId, 'layerId' => \$attackLayerId, 'attackId' => \$newAttackId/);
  assert.match(online, /'layerId' => onlineTokenLayerId\(\['layerId' => \$attack\['layerId'\] \?\? 'ground'\]\)/);
  assert.match(casting, /'layerId' => onlineTokenLayerId\(\$source, \['activeLayerId' => \$layerId\]\)/);
  assert.match(domains, /array_key_exists\('layerId', \$event\)[\s\S]*?\['basement', 'ground', 'upper'\]/);
});

test("la réutilisation d’un minuteur reste liée au combat et à sa scène", async () => {
  const online = await read("api/v1/online.php");
  const timerCommands = online.slice(
    online.indexOf("$command === 'timer.update'"),
    online.indexOf("$command === 'character.delete'")
  );
  assert.match(timerCommands, /\$command === 'timer\.update'[\s\S]*?\$initiative\['active'\]/);
  assert.match(timerCommands, /\$command === 'timer\.update'[\s\S]*?\$timers\[\$index\]\['sceneId'\][\s\S]*?\$sceneId/);
  assert.match(timerCommands, /\$round < \$readyRound[\s\S]*?timer_not_ready/);
});

test("les variantes de cadre sont bornées et les détails tactiques restent en lecture seule", async () => {
  const [domains, online] = await Promise.all([read("api/v1/domains.php"), read("api/v1/online.php")]);
  assert.match(domains, /frameVariant/);
  assert.match(domains, /\['player', 'creature', 'elite', 'boss', 'apostle'\]/);
  assert.match(online, /function normalizeOnlineTokenFrameVariant/);
  assert.match(online, /\$playerControlled \? 'player' : 'creature'/);
  const projection = online.slice(online.indexOf("function publicPlayerState"), online.indexOf("function readOnlineState"));
  assert.match(projection, /'frameVariant' => normalizeOnlineTokenFrameVariant/);
  assert.match(projection, /\$details = \$allied \|\| \(\$token\['revealDetailsToPlayers'\] \?\? false\) === true/);
  assert.match(projection, /if \(\$details\) \{[\s\S]*?foreach \(\['hp', 'maxHp', 'mana', 'maxMana'/);
  assert.match(projection, /if \(!\$details\) unset\(\$visible\['visionDistance'\], \$visible\['darkVision'\]\)/);
  assert.match(projection, /'publicHealth' => onlineHealthState/);
  assert.doesNotMatch(projection, /\$details = true/);
  assert.match(projection, /'controllable' => [^\n]*\$movementOwned && !\$paused/);
});

test("plusieurs MJ sont sérialisés par transaction sans verrou de session global", async () => {
  const [domains, online, index] = await Promise.all([
    read("api/v1/domains.php"), read("api/v1/online.php"), read("api/v1/index.php")
  ]);
  const patch = domains.slice(domains.indexOf("function patchApplicationDomains"), domains.indexOf("function reconcileApplicationMountedTokenDomains"));
  assert.match(patch, /beginTransaction\(\)/);
  assert.match(patch, /domainClockRecord\(\$connection, true\)/);
  assert.match(patch, /expectedRevision/);
  assert.match(patch, /domain_revision_conflict/);
  assert.match(patch, /invalid_domain_operation/);
  assert.match(patch, /rollBack\(\)/);
  assert.ok(
    patch.indexOf("$prepared = $operation === 'upsert'") < patch.indexOf("if ($expected !== $currentRevision)"),
    "un changement sémantiquement nul doit être écarté avant le contrôle de révision"
  );
  assert.match(domains, /function canonicalApplicationDomainValue/);
  assert.match(domains, /applicationDomainPayloadForComparison/);
  assert.match(domains, /protectApplicationDomainAgainstStaleEntityWrite/);
  assert.match(patch, /\$payload = \$change\['payload'\] \?\? null/);
  assert.match(patch, /applicationProtectPrivateResourceReceipts\(\$connection, \$payload[\s\S]*?applicationProtectPrivateDirectAttackReceipts\(\$connection, \$payload[\s\S]*?prepareApplicationDomainUpsert\(\$key, \$payload, \$current, true\)/);
  assert.match(online, /GROUP BY a\.id, a\.display_name, s\.effective_mode/);
  assert.match(index, /UNIQUE KEY uq_auth_sessions_account \(account_id\)/);
  assert.doesNotMatch(index, /UNIQUE KEY[^\n]+effective_mode/);
});

test("les fichiers de contrôle ne sont pas servis par Apache", async () => {
  const rules = await read(".htaccess");
  assert.match(rules, /tests\|\\\.github|tests\|\.github|tests\|\\\\\.github/);
  assert.match(rules, /\|md/);
});

test("le workflow backend épingle l’action de lecture du dépôt", async () => {
  const workflow = await read(".github/workflows/backend-check.yml");
  assert.match(workflow, /push:[\s\S]*?branches:[\s\S]*?- main/);
  assert.match(workflow, /actions\/checkout@08c6903cd8c0fde910a37f88322edcfb5dd907a8/);
  assert.doesNotMatch(workflow, /actions\/checkout@v5/);
  assert.match(workflow, /php tests\/domain-backward-compatibility\.php/);
  assert.match(workflow, /php tests\/complex-abilities-contract\.php/);
  assert.match(workflow, /statuses: write/);
  assert.match(workflow, /context="backend-check"/);
  assert.match(workflow, /GITHUB_RUN_ID/);
  assert.match(workflow, /\$\{\{ job\.status \}\}/);
});


test("la transformation Temps partage le routeur avec un contrôle MJ effectif propre", async () => {
  const [online, weather] = await Promise.all([read("api/v1/online.php"), read("api/v1/map-time-weather.php")]);
  assert.match(online, /if\(\$command==='map\.time-weather'\)\{try\{\$result=onlineMapTimeWeatherCommand\(/);
  assert.match(weather, /function onlineMapTimeWeatherCommand\([^)]*\):array \{\s*if\(!onlineIdentityIsGm\(\$identity\)\)throw new RuntimeException\([^;]+,403\);/);
});
