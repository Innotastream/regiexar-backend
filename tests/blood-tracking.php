<?php
declare(strict_types=1);

define('XAR_TACTICAL_FIXTURE_ONLY', true);
require __DIR__ . '/tactical-lifecycle.php';

$bloodTrackingChecks = 0;
$check = static function (bool $ok, string $message) use (&$bloodTrackingChecks): void {
    requireTactical($ok, $message);
    $bloodTrackingChecks++;
};

$db = fixture();
$characterKey = 'character:' . XAR_BLOOD_TRACKING_CHARACTER_ID;
$sourceKey = 'token:scene-one:token-player';
$targetKey = 'token:scene-one:token-monster';
$otherKey = 'token:scene-one:token-monster-two';
$mapKey = 'map:scene-one';
$character = [...$db->payload('character:character-player'), 'id'=>XAR_BLOOD_TRACKING_CHARACTER_ID, 'name'=>'Arvin'];
$db->put($characterKey, $character);
$db->put('roster', ['characterOrder'=>[XAR_BLOOD_TRACKING_CHARACTER_ID], 'players'=>[]]);
$source = [...$db->payload($sourceKey), 'characterId'=>XAR_BLOOD_TRACKING_CHARACTER_ID, 'layerId'=>'ground'];
$db->put($sourceKey, $source);
$target = $db->payload($targetKey);
$map = $db->payload($mapKey);
$arguments = ['sceneId'=>'scene-one', 'sourceTokenId'=>'token-player', 'targetTokenId'=>'token-monster', 'marked'=>true];
$mark = static fn (array $patch = [], bool $gm = false, string $account = 'account-player'): TestResponse =>
    runCommand($db, 'map.blood-tracking', [...$arguments, ...$patch], $gm, $account);
$state = static fn (): array => domainsToApplicationState($db->domains, $db->revision);
$projection = static fn (string $account = 'account-player', bool $stream = false): array =>
    publicPlayerState($state(), ['id'=>$account], [], $stream);

$check($mark([], false, 'another-player')->status === 403, 'Unrelated player cannot mark');
$check($mark(['sceneId'=>'scene-two'])->status === 409, 'Players must act on the published scene');
$check($mark(['marked'=>'true'])->status === 400, 'Mark requires a boolean');
$control = ['id'=>'control-test', 'label'=>'Contrôle fictif', 'controllerId'=>'another-player'];
$db->put($sourceKey, [...$source, 'controlEffect'=>$control]);
$check($mark([], false, 'another-player')->status === 403 && $mark()->status === 403,
    'Temporary control does not transfer the passive or let its owner act without control');
$db->put($sourceKey, [...$source, 'followCharacter'=>false, 'cloneSourceCharacterId'=>XAR_BLOOD_TRACKING_CHARACTER_ID]);
$check($mark()->status === 403 && $mark([], true, 'account-gm')->status === 403, 'An independent clone cannot be the source');
$db->put($sourceKey, [...$source, 'layerId'=>'upper']);
$check($mark()->status === 403, 'Arvin must be on the active floor to mark from the player menu');
$db->put($sourceKey, $source);
$db->put($targetKey, [...$target, 'hidden'=>true]);
$check($mark()->status === 404, 'An explicitly hidden target cannot be marked by a player');
$db->put($targetKey, [...$target, 'fixedStructure'=>['version'=>1]]);
$check($mark()->status === 404, 'A fixed structure cannot be marked as a creature');
$db->put($targetKey, $target);

$first = $mark();
$check($first->status === 200 && $first->body['marked'] === true && $first->body['deduplicated'] === false
    && $db->payload($targetKey)['bloodTrackingSourceTokenId'] === 'token-player', 'The visible target is marked on its token domain');
$afterFirst = $db->revision;
$check($mark()->body['deduplicated'] === true && $db->revision === $afterFirst, 'Duplicate mark does not cause another revision');
$check($db->payload($characterKey) === $character && $db->payload('activity')['playerActions'] === [],
    'Marking spends no resources and does not post a public action');
$check($mark(['targetTokenId'=>'token-monster-two'])->status === 200, 'A second creature can carry its own mark');

$indexKey = 'token-index:scene-one';
$index = $db->payload($indexKey);
$secondSourceKey = 'token:scene-one:token-second-source';
$db->put($indexKey, ['order'=>[...$index['order'], 'token-second-source']]);
$db->put($secondSourceKey, [...$source, 'id'=>'token-second-source']);
$check($mark(['sourceTokenId'=>'token-second-source'])->status === 409
    && $db->payload($targetKey)['bloodTrackingSourceTokenId'] === 'token-player', 'One mark cannot overwrite another');
$db->put($indexKey, $index);
unset($db->domains[$secondSourceKey]);

$db->put('initiative:scene-one', ['active'=>false, 'order'=>[], 'currentIndex'=>0]);
$db->put($targetKey, [...$db->payload($targetKey), 'controllerPlayerId'=>'another-player']);
$move = runCommand($db, 'token.move', ['sceneId'=>'scene-one', 'layerId'=>'ground', 'tokenId'=>'token-monster',
    'x'=>60.0, 'y'=>60.0], false, 'another-player');
$check($move->status === 200 && is_array($move->body['token'] ?? null)
    && !isset($move->body['token']['bloodTrackingSourceTokenId'])
    && $db->payload($targetKey)['bloodTrackingSourceTokenId'] === 'token-player',
    'Moving a marked target keeps its mark without leaking it to the target’s controller');
$db->put($targetKey, [...$target, 'bloodTrackingSourceTokenId'=>'token-player']);

$walls = emptyApplicationWallState(1600, 900);
$wallBits = str_repeat("\0", (int) ceil($walls['width']*$walls['height']/8));
for ($y = 0; $y < $walls['height']; $y++) {
    applicationSetMaskBit($wallBits, $y*$walls['width']+(int) floor($walls['width']/2), true);
}
$walls['mask'] = rtrim(strtr(base64_encode($wallBits), '+/', '-_'), '=');
$db->put($mapKey, [...$map, 'activeLayerId'=>'ground', 'walls'=>$walls, 'vision'=>['enabled'=>true, 'distance'=>40]]);
$db->put($targetKey, [...$db->payload($targetKey), 'x'=>65.0]);
$check($mark()->status === 404 && ($projection()['map']['bloodTrackingMarks'][0]['x'] ?? null) === 65.0,
    'A wall blocks normal targeting while the existing mark still follows the target');

$fog = ['version'=>1, 'enabled'=>true, 'width'=>$walls['width'], 'height'=>$walls['height'],
    'mask'=>rtrim(strtr(base64_encode(str_repeat("\xff", (int) ceil($walls['width']*$walls['height']/8))), '+/', '-_'), '=')];
$db->put($mapKey, [...$map, 'activeLayerId'=>'ground', 'fog'=>$fog]);
$db->put($targetKey, [...$db->payload($targetKey), 'x'=>82.0, 'y'=>61.0, 'layerId'=>'ground']);
$db->put($otherKey, [...$db->payload($otherKey), 'x'=>3.0, 'y'=>9.0, 'layerId'=>'upper', 'hidden'=>true]);
$check($mark()->status === 404, 'Tracking a marked creature through fog does not make it an eligible target');
$ownerMap = $projection()['map'];
$firstMark = ['targetTokenId'=>'token-monster', 'sourceTokenId'=>'token-player', 'layerId'=>'ground', 'x'=>82.0, 'y'=>61.0];
$otherMark = ['targetTokenId'=>'token-monster-two', 'sourceTokenId'=>'token-player', 'layerId'=>'upper', 'x'=>3.0, 'y'=>9.0];
$check(($ownerMap['bloodTrackingMarks'] ?? []) === [$firstMark, $otherMark],
    'Strictly minimal marker tracks live positions in fog, across floors and through the GM hidden flag');
$check(array_intersect(['token-monster','token-monster-two'], array_column($ownerMap['tokens'], 'id')) === [],
    'Markers are separate from regular pawn and targeting data');
$db->put($sourceKey, [...$source, 'controlEffect'=>$control]);
$check(($projection()['map']['bloodTrackingMarks'] ?? []) === [$firstMark, $otherMark], 'Temporary control leaves tracking private to Arvin’s owner');
$check(!isset($projection('another-player')['map']['bloodTrackingMarks'])
    && !isset($projection('account-player', true)['map']['bloodTrackingMarks']), 'Other players and the stream never receive the marker');
$db->put($sourceKey, $source);

$unmarked = $db->payload($targetKey);
unset($unmarked['bloodTrackingSourceTokenId']);
$check(preserveApplicationTokenPrivateState($unmarked, $db->payload($targetKey))['bloodTrackingSourceTokenId'] === 'token-player'
    && !isset(preserveApplicationTokenPrivateState($db->payload($targetKey), $unmarked)['bloodTrackingSourceTokenId']),
    'Generic token saves cannot remove or resurrect a mark');
$check($mark(['marked'=>false])->status === 403, 'Arvin cannot remove a permanent mark');
$clone = runCommand($db, 'token.clone', ['sceneId'=>'scene-one', 'tokenId'=>'token-monster'], true, 'account-gm');
$check($clone->status === 200 && !isset($clone->body['token']['bloodTrackingSourceTokenId']), 'A new clone does not inherit the marked target’s trace');

$db->put($sourceKey, [...$source, 'followCharacter'=>false]);
$check(!isset($projection()['map']['bloodTrackingMarks']), 'No legitimate Arvin on the scene means no private projection');
$remove = $mark(['sourceTokenId'=>null, 'marked'=>false], true, 'account-gm');
$check($remove->status === 200 && $remove->body['marked'] === false && !isset($db->payload($targetKey)['bloodTrackingSourceTokenId']),
    'The GM can remove the mark without the original source: ' . json_encode($remove->body));
$db->put($sourceKey, $source);
$check(($projection()['map']['bloodTrackingMarks'] ?? []) === [$otherMark], 'Removing one mark keeps every other trace');
$check($mark([], true, 'account-gm')->status === 200 && ($projection()['map']['bloodTrackingMarks'] ?? []) === [$firstMark, $otherMark],
    'The GM can mark a target even when it is hidden by the map');
echo json_encode(['ok'=>true, 'bloodTrackingChecks'=>$bloodTrackingChecks]), "\n";
