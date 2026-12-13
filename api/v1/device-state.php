<?php
declare(strict_types=1);
require_once __DIR__.'/door-pick.php';
require_once __DIR__.'/passive-rules.php';
require_once __DIR__ . '/character-statistics.php';
require_once __DIR__.'/complex-movement.php';
require_once __DIR__.'/fixed-structures.php';
require_once __DIR__.'/combat-round-lifecycle.php';
require_once __DIR__.'/tactical-effects.php';
require_once __DIR__.'/consumable-crafting.php';
require_once __DIR__.'/morale-conditions.php';
require_once __DIR__.'/passive-abilities.php';
require_once __DIR__.'/unit-authority.php';
require_once __DIR__.'/metamorphosis.php';
require_once __DIR__.'/attack-enhancements.php';
require_once __DIR__.'/device-items.php';
require_once __DIR__.'/contact-effect-zones.php';
require_once __DIR__.'/poison-runtime.php';
require_once __DIR__.'/manaception.php';
require_once __DIR__.'/stationary-launcher.php';

// Native PHP counterpart of public/device-state.js. Storage and dice are
// supplied by the authority inside its existing transaction/clock lock.
function dsError(string $message, int $status = 409): never { throw new RuntimeException($message, $status); }
function dsImage(mixed $value): string {
    if(!is_string($value)||strlen($value)>4096||preg_match('/[\x00\r\n]/',$value))return '';
    $image=trim($value);
    if(preg_match('#^/media/[A-Za-z0-9_-]{24}$#D',$image)===1)return $image;
    if(strlen($image)>2048)return '';
    $url=parse_url($image);
    return is_array($url)&&strtolower($url['scheme']??'')==='https'&&strtolower($url['host']??'')==='regie-xar-tsaroth.fr'&&!isset($url['user'],$url['pass'])&&!isset($url['user'])&&!isset($url['pass'])&&!isset($url['port'])?$image:'';
}
function dsAmount(mixed $value, int $minimum = 0): int {
    if (!is_int($value) || $value < $minimum || $value > 1000000000) dsError('Renseignez une quantité entière valide.', 400);
    return $value;
}
function dsNumber(mixed $value): bool { return (is_int($value) || is_float($value)) && is_finite((float)$value); }
function dsInt(mixed $value, int $minimum, int $maximum, int $fallback): int {
    return is_numeric($value) && (float)$value === (float)(int)$value && $value >= $minimum && $value <= $maximum ? (int)$value : $fallback;
}
function dsBatteryRadiusCells(array $definition): int {
    return dsInt($definition['radiusCells']??null,1,100,2);
}
function dsStats(): array { return applicationStatIds(); }
function dsCastingChoices(mixed $value): array { return is_array($value) ? array_values(array_unique(array_intersect($value, dsStats()))) : []; }
function dsInfusion(mixed $value): ?array {
    if (!is_array($value)) return null;
    if (($value['version'] ?? 1) !== 1) dsError('Cette infusion provient d’une version plus récente.');
    if (($value['enabled'] ?? false) !== true) return null;
    return ['version'=>1,'enabled'=>true,'ratio'=>dsInt($value['ratio']??null,1,100,1),'minimumMana'=>dsInt($value['minimumMana']??null,0,1000000,0),'refundOnMiss'=>($value['refundOnMiss']??true)!==false];
}
function dsTextSlice(string $text,int $start,int $length):string {if(function_exists("mb_substr"))return mb_substr($text,$start,$length);preg_match_all("/./us",$text,$parts);return implode("",array_slice($parts[0]??[],$start,$length));}
function dsRider(mixed $value): ?array {
    if (!is_array($value) || trim((string)($value['label']??''))==='') return null;
    if (($value['version']??1)!==1) dsError('Cet effet provient d’une version plus récente.');
    return ['version'=>1,...(($value['resistance']??true)===false?['resistance'=>false]:[]),'label'=>dsTextSlice(trim($value['label']),0,240),'turns'=>dsInt($value['turns']??null,1,100,1),
        ...(($value['trigger']??'')==='attempt'?['trigger'=>'attempt']:[]),
        ...(!empty($value['attackPenalty'])?['attackPenalty'=>dsInt($value['attackPenalty'],1,100,15)]:[]),
        ...(($value['expiry']??'')==='end-next-turn'?['expiry'=>'end-next-turn']:[]),
        ...(($value['fallbackExpiry']??'')==='end-next-turn'?['fallbackExpiry'=>'end-next-turn']:[]),
        ...(trim((string)($value['criticalLabel']??''))!==''?['criticalLabel'=>dsTextSlice(trim($value['criticalLabel']),0,240)]:[]),
        ...(is_array($value['escape']??null)&&is_array($value['escape']['penalties']??null)&&array_is_list($value['escape']['penalties'])&&count($value['escape']['penalties'])>=1&&count($value['escape']['penalties'])<=100
            &&count(array_filter($value['escape']['penalties'],static fn($p)=>is_int($p)&&$p>=-100&&$p<=100))===count($value['escape']['penalties'])
            ? ['escape'=>['statId'=>in_array($value['escape']['statId']??'',dsStats(),true)?$value['escape']['statId']:'character-stat-force','penalties'=>$value['escape']['penalties'],...(($value['escape']['atTurnStart']??false)===true?['atTurnStart'=>true]:[])]]:[]),
        'resistanceStatId'=>in_array($value['resistanceStatId']??'',dsStats(),true)?$value['resistanceStatId']:'character-stat-force',
        'fallbackLabel'=>dsTextSlice(trim((string)($value['fallbackLabel']??'')),0,240),'fallbackTurns'=>dsInt($value['fallbackTurns']??null,1,100,1),
        'immunityLabel'=>dsTextSlice(trim((string)($value['immunityLabel']??'')),0,240),'blocksMovement'=>($value['blocksMovement']??false)===true,'fallbackBlocksMovement'=>($value['fallbackBlocksMovement']??false)===true,'blocksActions'=>($value['blocksActions']??false)===true,'fallbackBlocksActions'=>($value['fallbackBlocksActions']??false)===true];
}
function dsDefinition(mixed $v): array {
    if (!is_array($v) || !in_array($v['kind']??'', ['battery','launcher','explosive','dome','beam','structure'], true)) dsError('Choisissez un type de dispositif valide.',400);
    if (($v['version']??1)!==1) dsError('Ce dispositif provient d’une version plus récente.');
    if($v['kind']==='structure')return applicationFixedStructureDefinition($v);
    $int=static fn($key,$min,$max,$fallback)=>dsInt($v[$key]??null,$min,$max,$fallback);
    $formula=static fn($key,$fallback)=>validApplicationAbilityFormula($v[$key]??null)?strtolower(preg_replace('/\s+/','',$v[$key])):$fallback;
    $damage=static fn($fallback)=>applicationDamageType($v['damageType']??null)??$fallback;
    $stat=static fn($key,$fallback)=>in_array($v[$key]??'',dsStats(),true)?$v[$key]:$fallback;
    $base=['version'=>1,'kind'=>$v['kind'],'interactionRangeCells'=>$int('interactionRangeCells',0,100,2),...($v['kind']!=='explosive'?['maximumInstances'=>$int('maximumInstances',1,100,1)]:[])];
    return match($v['kind']) {
        'battery'=>[...$base,'canPack'=>($v['canPack']??true)!==false,'radiusCells'=>dsBatteryRadiusCells($v),'chargeRatio'=>$int('chargeRatio',1,100,2),'requireDirectRange'=>($v['requireDirectRange']??true)!==false],
        'launcher'=>[...$base,'canPack'=>($v['canPack']??true)!==false,'damageFormula'=>$formula('damageFormula','1d35'),'damageType'=>$damage('physical'),...applicationOptionalDamageElement($v),
            'infusion'=>dsInfusion([...($v['infusion']??[]),'enabled'=>true,'minimumMana'=>$v['infusion']['minimumMana']??5,'refundOnMiss'=>false]),
            'firingStats'=>dsCastingChoices($v['firingStats']??null)?:['character-stat-intelligence','character-stat-dexterity'],
            'ammoTemplateId'=>preg_match('/^[A-Za-z0-9_-]{1,180}$/D',(string)($v['ammoTemplateId']??''))===1?$v['ammoTemplateId']:'','projectile'=>($v['projectile']??true)!==false],
        'explosive'=>[...$base,'craftManaCost'=>$int('craftManaCost',0,1000000,10),'maximumInventory'=>$int('maximumInventory',1,100,5),
            'minimumDelay'=>$int('minimumDelay',1,100,1),'maximumDelay'=>max($int('minimumDelay',1,100,1),$int('maximumDelay',1,100,3)),
            'radiusCells'=>$int('radiusCells',1,100,4),'damageFormula'=>$formula('damageFormula','1d60+12'),'damageType'=>$damage('magical'),...applicationOptionalDamageElement($v),'gmApproval'=>true],
        'dome'=>[...$base,'canSetDown'=>($v['canSetDown']??true)!==false,'radiusCells'=>$int('radiusCells',1,100,5),'channelStartTurn'=>$int('channelStartTurn',1,100,3),
            'channelManaCost'=>$int('channelManaCost',0,1000000,10),'penaltyIncrement'=>$int('penaltyIncrement',0,100,10),'channelStatId'=>$stat('channelStatId','character-stat-intelligence'),
            'projectileStatId'=>$stat('projectileStatId','character-stat-dexterity'),'damagePercent'=>$int('damagePercent',0,100,50),'pointBlankCells'=>$int('pointBlankCells',0,100,1),
            'affectAllies'=>true,'affectEnemies'=>true],
        default=>[...$base,'canPack'=>($v['canPack']??true)!==false,'delayTurns'=>$int('delayTurns',1,100,1),'lengthCells'=>$int('lengthCells',1,100,20),'widthCells'=>$int('widthCells',1,100,1),...(array_key_exists('unlimitedRange',$v)?['unlimitedRange'=>$v['unlimitedRange']===true]:[]),...(array_key_exists('affectUnseen',$v)?['affectUnseen'=>$v['affectUnseen']===true]:[]),
            'falloffPercent'=>$int('falloffPercent',0,100,10),'damageType'=>$damage('magical'),...applicationOptionalDamageElement($v),'consentRequired'=>true,'repairRequiresGm'=>true]
    };
}
function dsEmpty(): array { return ['version'=>1,'devices'=>[],'craftRequests'=>[],'pendingRolls'=>[],'timedConditions'=>[],'receipts'=>[]]; }
require_once __DIR__.'/spell-fields.php';
function dsStore(mixed $value): array {
    if ($value===null) return dsEmpty();
    if (!is_array($value) || ($value['version']??0)!==1) dsError('Ces dispositifs proviennent d’une version plus récente. Ils ont été conservés.');
    foreach (['devices','craftRequests','pendingRolls','timedConditions','receipts'] as $key) if (!is_array($value[$key]??null) || !array_is_list($value[$key]) || count($value[$key])>($key==='receipts'?2048:1000)) dsError('Le registre des dispositifs est invalide.');
    if(array_key_exists('spellFields',$value))$value['spellFields']=applicationSpellFields($value['spellFields']);
    if(array_key_exists('contactZones',$value))$value['contactZones']=applicationContactZones($value['contactZones']);
    if(array_key_exists('drowCoatings',$value))$value['drowCoatings']=applicationDrowCoatings($value['drowCoatings']);
    if (array_key_exists('pendingStationMana', $value)) {
        if (!is_array($value['pendingStationMana'])) dsError('La réserve de mana tellurique est invalide.');
        foreach ($value['pendingStationMana'] as $unitId => $mana) {
            if (!preg_match('/^[A-Za-z0-9_-]{1,180}$/D', (string) $unitId)
                || !dsNumber($mana) || $mana < 0 || $mana > XAR_STATION_MANA_MAX) dsError('La réserve de mana tellurique est invalide.');
        }
    }
    $ids=[];
    foreach ($value['devices'] as $entry) {
        if (!is_string($entry['id']??null) || isset($ids[$entry['id']]) || !is_int($entry['revision']??null) || $entry['revision']<1
            || !in_array($entry['status']??'', ['active','preparing','packed','inventory','awaiting-launch','spent','stopped','failed','broken','repaired','detached'],true)
            || empty($entry['creatorCharacterId']) || empty($entry['sceneId']) || !dsNumber($entry['x']??null) || !dsNumber($entry['y']??null)) dsError('Le registre des dispositifs est invalide.');
        dsDefinition($entry['definition']); $ids[$entry['id']]=true;
        if($entry['status']==='detached'&&(!physicalDevice($entry)||!in_array($entry['detachedStatus']??'', ['active','broken'],true)))dsError('L’état du dispositif retiré est invalide.');
        if($entry['definition']['kind']==='dome'&&array_key_exists('mode',$entry)&&!in_array($entry['mode'],['carried','placed'],true))dsError('L’état du bouclier est invalide.');
        if(isset($entry['image'])&&$entry['image']!==''&&dsImage($entry['image'])==='')dsError('L’image du dispositif est invalide.',400);
        if(array_key_exists('size',$entry))normalizeItemSize($entry['size']);
        if (isset($entry['mana'])&&(!dsNumber($entry['mana'])||$entry['mana']<0||$entry['mana']>1000000000))dsError('La réserve de mana de ce dispositif est invalide.');
        if (array_key_exists('packCycle',$entry)) {
            $cycle=$entry['packCycle'];
            if (!is_array($cycle)||!validApplicationDomainIdentifier($cycle['sceneId']??null,80)
                || !is_string($cycle['combatId']??null)||strlen($cycle['combatId'])>180
                || !is_int($cycle['turnSerial']??null)||$cycle['turnSerial']<0
                || !is_bool($cycle['placed']??null)||!is_bool($cycle['packed']??null))
                dsError('Le suivi du tour du lanceur est invalide.');
        }
    }
    return $value;
}
function dsIndex(array $list, string $id): int { foreach($list as $index=>$entry) if (($entry['id']??'')===$id) return $index; return -1; }
function dsOwner(array $state,array $actor,string $id): int {
    $index=dsIndex($state['characters']??[],$id); if($index<0) dsError('Cette fiche n’existe plus.',404);
    if (($actor['role']??'')!=='gm' && ($state['characters'][$index]['ownerPlayerId']??'')!==$actor['id']) dsError('Cette fiche ne vous appartient pas.',403);
    return $index;
}
function dsToken(array $state,array $owner,array $args): array {
    foreach($state['map']['tokens']??[] as $token) if (($token['id']??'')===($args['sourceTokenId']??'') && unitIdForToken($token)===$owner['id']
        && (($owner['effectiveRole']??'')==='gm'||!($token['hidden']??false))
        && ($token['layerId']??'ground')===($state['map']['activeLayerId']??'ground')) {
        if(unitUsesCharacterSheet($token))$token=synchronizeOnlineCharacterToken($token,$owner);
        if (($owner['resources']['hp']??$token['hp']??0)<=0||($owner['healthOverride']??'')==='dead'||($token['healthOverride']??'')==='dead') dsError('Un personnage KO ou mort ne peut pas utiliser ce dispositif.');
        dsAssertActions($state,$token,$state['activeSceneId']);
        return $token;
    }
    dsError('Placez votre personnage sur le niveau courant avant cette action.');
}
function dsAssertActions(array $state,array $token,string $sceneId):void {
    $resistanceTarget=null;
    foreach($state['devices']['timedConditions']??[] as $condition)if($condition['sceneId']===$sceneId&&$condition['remainingTurns']>0&&($condition['blocksActions']??false)&&($condition['targetTokenId']===($token['id']??'')||unitUsesCharacterSheet($token)&&!empty($condition['targetCharacterId'])&&$condition['targetCharacterId']===($token['characterId']??''))) {
        if (applicationElementalConditionSuppressed($resistanceTarget??=applicationElementalResistanceTarget($token,$state,$sceneId), $condition['label'] ?? null)) continue;
        dsError('Ce personnage est '.strtolower($condition['label']).' et ne peut pas agir jusqu’à la fin de cet effet.',423);
    }
}
function dsTurn(array $state,array $actor,array $token): void {
    $i=$state['initiative']??[];
    if ($actor['role']!=='gm' && ($i['active']??false) && ($i['order'][$i['currentIndex']??0]??'')!==$token['id']) dsError('Cette action attend le tour de votre personnage.',403);
}
function dsAbility(array $owner,string $id): array {
    foreach($owner['abilities']??[] as $entry) if ($entry['id']===$id && ($entry['effect']??'')==='device')
        return applicationConfiguredStationaryLauncherAbility(applicationConfiguredStructureSizing($entry));
    dsError('Ce dispositif n’existe plus dans vos compétences.',404);
}
function dsDistance(array $a,array $b,array $map,bool $diagonalAsOne=false,bool $fromEdges=false): float { return applicationMapDistanceInCells($a,$b,$map,$diagonalAsOne,$fromEdges); }

function dsReach(array $state,array $token,array $device): void {
    if ($device['sceneId']!==$state['activeSceneId'] || ($token['layerId']??'ground')!==$device['layerId']
        || $device['definition']['interactionRangeCells']>0 && dsDistance($token,$device,$state['map'])>$device['definition']['interactionRangeCells']) dsError('Ce dispositif n’est pas à portée sur ce niveau.');
}
function dsDevice(array $store,string $id,bool $active=true): int {
    $index=dsIndex($store['devices'],$id); if($index<0 || $active && $store['devices'][$index]['status']!=='active') dsError('Ce dispositif n’est plus disponible.',404); return $index;
}
function dsResource(array &$state,array &$owner,string $resource,int|float $delta): void {
    $isCharacter=isset($owner['resources'])&&is_array($owner['resources']);
    if($isCharacter)$resources=&$owner['resources'];else $resources=&$owner;
    $maximum=max(0,(float)($resources['max'.ucfirst($resource)]??0));
    $current=max(0,min($maximum,(float)($resources[$resource]??0))); if($current+$delta<0) dsError('Mana insuffisant pour cette action.');
    $resources[$resource]=min($maximum,$current+$delta);$owner['_updatedAt']=(int)floor(microtime(true)*1000);
    if($isCharacter){persistUnitResources($state,$owner);return;}
    if(!$isCharacter){foreach($state['scenes']??[] as $s=>$scene)if($scene['id']===$state['activeSceneId'])foreach($scene['combat']['map']['tokens']??[] as $t=>$token)if($token['id']===$owner['id'])$state['scenes'][$s]['combat']['map']['tokens'][$t][$resource]=$resources[$resource];return;}
    foreach($state['map']['tokens']??[] as $index=>$token) if(($token['characterId']??'')===$owner['id'] && ($token['followCharacter']??true)!==false && empty($token['linkedTokenId'])) $state['map']['tokens'][$index][$resource]=$owner['resources'][$resource];
    foreach($state['scenes']??[] as $s=>$scene) foreach($scene['combat']['map']['tokens']??[] as $t=>$token) if(($token['characterId']??'')===$owner['id'] && ($token['followCharacter']??true)!==false && empty($token['linkedTokenId'])) $state['scenes'][$s]['combat']['map']['tokens'][$t][$resource]=$owner['resources'][$resource];
}
function dsProvider(array $store,array $source,array $map,string $sceneId,callable $direct): ?int {
    $found=[];
    foreach ($store['devices'] as $index=>$device) {
        $definition=$device['definition'];
        if ($device['status']!=='active'||$definition['kind']!=='battery'||$device['sceneId']!==$sceneId
            ||$device['layerId']!==($source['layerId']??'ground')) continue;
        $distance=dsDistance($source,$device,$map);
        if ($distance>dsBatteryRadiusCells($definition)
            ||(($definition['requireDirectRange']??true)!==false&&!$direct($source,$device,$map))) continue;
        $found[]=['index'=>$index,'distance'=>$distance,'id'=>$device['id']];
    }
    usort($found,static fn($a,$b)=>($a['distance']<=>$b['distance'])?:strcmp($a['id'],$b['id'])); return $found[0]['index']??null;
}
function dsPayPersonalMana(array &$state,array &$owner,int|float $value): array {
    if(!is_finite((float)$value)||$value<0||$value>1000000000||floor($value*2)!==$value*2.0)dsError('Montant de mana invalide.');
    if($value>0)dsResource($state,$owner,'mana',-$value);
    if(isset($owner['resources'])&&($owner['unitKind']??'')!=='token')return ['kind'=>'character','characterId'=>$owner['id'],'value'=>$value];
    return ['kind'=>'token','tokenId'=>$owner['unitTokenId']??$owner['id'],'sceneId'=>$owner['unitSceneId']??$state['activeSceneId'],'value'=>$value];
}
function dsBombCount(array $state,array $store,string $id): int {
    $ids=[]; foreach($store['devices'] as $device) if($device['definition']['kind']==='explosive') $ids[$device['itemId']]=true;
    return count(array_filter($state['items']['instances']??[],static fn($item)=>isset($ids[$item['id']]) && $item['location']['kind']==='inventory' && $item['location']['characterId']===$id));
}
function dsAssertItemLimits(array $state):void {
    $bombs=[];foreach($state['devices']['devices']??[] as $device)if($device['definition']['kind']==='explosive')$bombs[$device['itemId']]=$device;
    $inventories=[];foreach($state['items']['instances']??[] as $item){$bomb=$bombs[$item['id']]??null;if(!$bomb||$item['location']['kind']!=='inventory')continue;$id=$item['location']['characterId'];$entry=$inventories[$id]??['count'=>0,'maximum'=>$bomb['definition']['maximumInventory']];$entry['count']++;$entry['maximum']=min($entry['maximum'],$bomb['definition']['maximumInventory']);$inventories[$id]=$entry;if($entry['count']>$entry['maximum'])dsError('Le nombre maximal de bombes dans cet inventaire serait dépassé.');}
}
function dsAppend(array &$store,array $device): array { if(count($store['devices'])>=1000 || dsIndex($store['devices'],$device['id'])>=0) dsError('Le registre des dispositifs est plein.'); $store['devices'][]=$device; return $device; }
function dsPlacement(array $state,array $actor,array $token,array $definition,array $args,array $context): array {
    $layerId=$token['layerId']??'ground';
    if(($args['layerId']??$layerId)!==$layerId)dsError('Le niveau de la pose a changé. Choisissez à nouveau un point sur ce niveau.');
    if(!array_key_exists('x',$args)&&!array_key_exists('y',$args))return ['x'=>$token['x'],'y'=>$token['y'],'layerId'=>$layerId];
    if(!dsNumber($args['x']??null)||!dsNumber($args['y']??null)||$args['x']<0||$args['x']>100||$args['y']<0||$args['y']>100)dsError('Choisissez une position valide sur la carte.',400);
    $point=['x'=>$args['x'],'y'=>$args['y'],'layerId'=>$layerId];
    if($definition['interactionRangeCells']>0&&dsDistance($token,$point,$state['map'])>$definition['interactionRangeCells'])dsError('Posez le dispositif à portée de votre personnage.');
    if(isset($context['direct'])&&!($context['direct'])($token,$point,$state['map']))dsError('Un mur empêche de poser le dispositif ici.');
    if($actor['role']!=='gm'&&isset($context['visible'])&&!($context['visible'])($point))dsError('Choisissez une position visible sur le niveau courant.',403);
    return $point;
}
function dsInteraction(array $state,array $actor,array $token,array $device,array $context): void {
    dsReach($state,$token,$device);
    if(isset($context['direct'])&&!($context['direct'])($token,$device,$state['map']))dsError('Un mur empêche de manipuler le dispositif.');
    if($actor['role']!=='gm'&&isset($context['visible'])&&!($context['visible'])($device))dsError('Ce dispositif n’est pas visible.',403);
}
function dsDomeMode(array $args,array $definition): string {
    $mode=$args['mode']??'carried';
    if(!in_array($mode,['carried','placed'],true))dsError('Choisissez si le bouclier est porté ou posé.',400);
    if($mode==='placed'&&!$definition['canSetDown'])dsError('Ce bouclier doit rester porté.',400);
    return $mode;
}
function dsDeploymentPosition(array $state,array $actor,array $token,array $definition,array $args,array $context): array {
    if ($definition['kind']==='dome'&&dsDomeMode($args,$definition)==='carried') {
        return ['x'=>$token['x'],'y'=>$token['y'],'layerId'=>$token['layerId']??'ground'];
    }
    return dsPlacement($state,$actor,$token,$definition,$args,$context);
}
function dsAssertDeploymentLimit(array $store,string $ownerId,array $ability):void {
    if(!in_array($ability['device']['kind']??'',['battery','launcher','dome','beam'],true))return;
    $maximum=dsInt($ability['device']['maximumInstances']??null,1,100,1);$count=0;
    foreach($store['devices']??[] as $device)if($device['creatorCharacterId']===$ownerId&&$device['abilityId']===$ability['id']&&in_array($device['status'],['active','preparing','inventory','packed','broken','detached'],true))$count++;
    if($count>=$maximum)dsError('Cette compétence autorise '.$maximum.' machine'.($maximum>1?'s':'').' simultanée'.($maximum>1?'s':'').' par unité. Réutilisez les appareils existants, y compris ceux rangés ou en attente de réparation.');
}
function dsDeployment(array &$state,array &$store,array $actor,array $owner,array $token,array $ability,array $args,array $position,array $context,array &$effects,int $launcherFatiguePaid=0): array {
    dsAssertDeploymentLimit($store,$owner['id'],$ability);
    $definition=dsDefinition($ability['device']); $extra=match($definition['kind']) {
        'battery'=>['mana'=>$store['pendingStationMana'][$owner['id']] ?? 0], 'dome'=>['mode'=>dsDomeMode($args,$definition),'channelCount'=>0,'activeTurns'=>0,'lastChannelTurn'=>null],
        'beam'=>['mana'=>0,'participants'=>array_map(static fn($id)=>['characterId'=>$id,'status'=>'pending'],$args['participantCharacterIds']),'mark'=>$args['mark'],'waitingForConsent'=>true],
        'structure'=>['status'=>'preparing','controlOnly'=>true,'variantId'=>applicationQuoteStructureSize($definition,$args)['variantId'],...(array_key_exists('structureSize',$args)?['structureSize'=>applicationQuoteStructureSize($definition,$args)['size']]:[]),'preparationRemainingTurns'=>$definition['preparationTurns']],default=>[] };
    if ($definition['kind'] === 'dome') {
        $clock = $state['initiative'] ?? [];
        $round = applicationDotPlacementRound($clock, $token['id'])['lastTargetRound'] ?? 0;
        if ($round > 0) $extra += ['lastChannelCombatId'=>$clock['combatId'] ?? '', 'lastChannelRound'=>$round];
    }
    if (applicationIsStationaryLauncherAbility($ability)) {
        $cycle=applicationStationaryLauncherCycle($state,$owner['id'],'placed');
        applicationPayStationaryLauncherPlacement($state,$owner,$token,$launcherFatiguePaid);
        if ($cycle!==null) $extra['packCycle']=$cycle;
    }
    $device=dsAppend($store,['id'=>($context['id'])('device'),'revision'=>1,'status'=>'active','creatorCharacterId'=>$owner['id'],'controllerAccountId'=>$owner['ownerPlayerId']?:$actor['id'],
        'sourceTokenId'=>$token['id'],'abilityId'=>$ability['id'],'ability'=>$ability,'name'=>$ability['name'],'image'=>dsImage($ability['image']??''),'sceneId'=>$state['activeSceneId'],'x'=>$token['x'],'y'=>$token['y'],'layerId'=>$token['layerId']??'ground','definition'=>$definition,
        'activatedRound'=>(int)($state['initiative']['round']??1),'activatedTurn'=>(int)($state['initiative']['turnSerial']??0),...$extra,...$position]);
    if ($definition['kind'] === 'battery' && isset($store['pendingStationMana'][$owner['id']]))
        unset($store['pendingStationMana'][$owner['id']]);
    if($definition['kind']==='structure'&&empty($state['initiative']['active'])){$i=dsIndex($store['devices'],$device['id']);$store['devices'][$i]['preparationRemainingTurns']=0;applicationCompleteFixedStructure($state,$store['devices'][$i],$effects,$context);return $store['devices'][$i];}
    return $device;
}
function dsCompleteBomb(array &$device,array $state,array $token,array $args,bool $success): void {
    if ($success) dsSeedDeviceCycleClock($device, $state['initiative']);
    $device=array_replace($device,['status'=>$success?'active':'failed','revision'=>$device['revision']+1,'sourceTokenId'=>$token['id'],'sceneId'=>$state['activeSceneId'],'layerId'=>$token['layerId']??'ground',
        'operatorCharacterId'=>unitIdForToken($token),'controllerAccountId'=>(unitById($state,unitIdForToken($token),false)['ownerPlayerId']??'')?:$device['controllerAccountId'],
        'x'=>$args['x'],'y'=>$args['y'],'remainingTurns'=>$args['delay'],'activatedRound'=>(int)($state['initiative']['round']??1),'lastTickRound'=>(int)($state['initiative']['round']??1)]);
}
function dsDeviceSource(array $state,array $device):?array {
    $fallback=null;foreach($state['map']['tokens']??[] as $token)if(unitIdForToken($token)===$device['creatorCharacterId']){
        if($token['id']===$device['sourceTokenId'])return $token;
        if(($token['layerId']??'ground')===$device['layerId'])$fallback??=$token;
    }return $fallback;
}
function dsCanonical(mixed $value): mixed {
    if(!is_array($value)) return $value;
    if(!array_is_list($value)) ksort($value,SORT_STRING);
    foreach($value as $key=>$entry) $value[$key]=dsCanonical($entry); return $value;
}
function assertPhysicalDeviceItemAction(array &$state,array $actor,string $command,array $args,array $context=[]):?array {
    if($command==='item.transfer'&&is_array($args['itemIds']??null)){$ids=$args['itemIds'];unset($args['itemIds']);foreach($ids as $itemId)assertPhysicalDeviceItemAction($state,$actor,$command,[...$args,'itemId'=>$itemId],$context);return null;}
    if($command==='item.spawn')foreach($state['devices']['devices']??[] as $entry)if(physicalDevice($entry))foreach($state['items']['instances']??[] as $item)if($item['id']===($entry['itemId']??'')&&$item['templateId']===($args['templateId']??''))dsError('Cette machine est gérée par sa compétence. Réutilisez son exemplaire existant.');
    $deviceIndex=null;foreach($state['devices']['devices']??[] as $index=>$entry)if(($entry['itemId']??'')===($args['itemId']??'')&&physicalDevice($entry)){$deviceIndex=$index;break;}
    if($deviceIndex===null)return null;
    $device=&$state['devices']['devices'][$deviceIndex];
    if($command==='item.transfer')dsError('Ce dispositif est lié à son créateur et ne peut pas être donné à une autre unité.',403);
    if(!in_array($command,['item.drop','item.pickup'],true))return null;
    if(($args['characterId']??'')!==$device['creatorCharacterId'])dsError('Seul le créateur peut transporter ce dispositif.',403);
    if(in_array($device['status'],['detached','broken'],true))dsError('Ce pion a été retiré ou cet appareil doit être réparé. Le MJ peut le rendre à son créateur.');
    if(($device['definition']['canPack']??true)===false)dsError('Ce dispositif ne peut pas être transporté.');
    $owner=ownedUnit($state,$actor,$args['characterId']??'');$token=dsToken($state,$owner,['sourceTokenId'=>$args['tokenId']??'']);dsTurn($state,$actor,$token);
    if($command==='item.pickup')dsInteraction($state,$actor,$token,$device,$context);
    return applicationApplyStationaryLauncherHandling($state,$device,$owner,$token,$command==='item.drop');
}
function applicationApplyDeviceCommand(array $state,array $actor,string $command,array $args,array $context): array {
    $state['devices']=dsStore($state['devices']??null); $store=&$state['devices']; $effects=[]; $result=[];
    if(preg_match('/^[A-Za-z0-9_-]{16,80}$/D',(string)($args['requestId']??''))!==1) dsError('Référence d’action invalide.',400);
    $signature=json_encode(dsCanonical(['command'=>$command,'args'=>$args]),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    foreach($store['receipts'] as $receipt) if($receipt['requestId']===$args['requestId']) {
        if($receipt['actorId']!==$actor['id'] || $receipt['role']!==$actor['role']) dsError('Cette action appartient à une autre session effective.',403);
        if($receipt['signature']!==$signature) dsError('Cette référence correspond à une autre action.');
        return ['state'=>$state,'effects'=>[],'result'=>[...$receipt['result'],'deduplicated'=>true]];
    }
    if(count($store['receipts'])>=2048) dsError('Le journal de sécurité des dispositifs est plein.',429);
    if(($state['tacticalSync']['paused']??false) && $actor['role']!=='gm') dsError('La table est verrouillée.',423);
    if(!empty($args['sceneId']) && $args['sceneId']!==$state['activeSceneId']) dsError('La scène a changé.');
    $sceneId=$state['activeSceneId']; $id=$context['id']; $now=$context['now'];
    $maintainsDeviceItems=!in_array($command,['device.mana.set','device.move','structure.web.place','varska.drow-coat'],true);
    if($maintainsDeviceItems)ensureDeviceItems($state,$id);
    if($command==='structure.web.place'){
        if($actor['role']!=='gm')dsError('Seul le MJ peut poser une toile depuis les obstacles.',403);
        $map=$state['map'];$layerId=$map['activeLayerId']??'ground';$layer=$map['layers'][$layerId]??$map;
        if(($args['sceneId']??null)!==$sceneId||($args['layerId']??null)!==$layerId||empty($layer['background']))dsError('Ouvrez une carte sur ce niveau pour poser la toile.',409);
        foreach(['x','y'] as $axis)if(!dsNumber($args[$axis]??null)||$args[$axis]<0||$args[$axis]>100)dsError('Choisissez une position valide sur la carte.',400);
        if(count($map['tokens'])>=2000)dsError('La limite de pions de cette scène est atteinte.',429);
        $web=applicationPlaceSilkWeb($state,$args,$id('structure-web'),(int)round(strtotime($now)*1000));
        $result=['tokenId'=>$web['id']];
        $effects[]=['type'=>'structure.created','tokenId'=>$web['id'],'sceneId'=>$sceneId,'layerId'=>$layerId];
    } elseif($command==='varska.drow-coat'){
        $result=applicationDrowCoatWeapon($state,$actor,$args,$context);
    } elseif($command==='appearance.change'){
        $ti=dsIndex($state['map']['tokens'],$args['sourceTokenId']??'');if($ti<0)dsError('Ce pion n’existe plus.');$token=&$state['map']['tokens'][$ti];
        $owner=ownedUnit($state,$actor,unitIdForToken($token));
        if(($token['layerId']??'ground')!==($args['layerId']??$state['map']['activeLayerId']??'ground')||$actor['role']!=='gm'&&(!empty($token['hidden'])||!empty($token['dimSilhouette'])))dsError('Ce pion n’est pas disponible sur ce niveau.',403);
        $ability=null;foreach($owner['abilities']??[] as $candidate)if($candidate['id']===($args['abilityId']??''))$ability=$candidate;
        $oi=applicationCosmeticOwnerIndex($state,$owner);
        if($oi>=0)$result=applicationChangeCosmeticForm($token,$state['characters'][$oi],$ability,$args,$id('appearance'));
        else $result=applicationChangeCosmeticForm($token,$token,$ability,$args,$id('appearance'));
        unset($token);
    } elseif($command==='condition.activate'){$result=applicationActivateMoraleCondition($state,$actor,$args);
    } elseif($command==='effect.revoke') {
        $ti=dsIndex($state['map']['tokens'],$args['tokenId']??'');if($ti<0)dsError('Ce pion n’existe plus.');$token=&$state['map']['tokens'][$ti];
        if(($args['kind']??'')==='appearance'){$owner=ownedUnit($state,$actor,unitIdForToken($token));if(!($token['appearanceState']['active']??false)||$token['appearanceState']['id']!==($args['effectId']??''))dsError('Cette apparence a changé.');$oi=applicationCosmeticOwnerIndex($state,$owner);$released=$oi>=0?applicationReleaseCosmeticForm($token,$state['characters'][$oi]):applicationReleaseCosmeticForm($token,$token);if(!$released){$token['appearanceState']['active']=false;$token['image']=$token['appearanceState']['baseImage'];}}
        else{if($actor['role']!=='gm')dsError('Seul le MJ peut révoquer cet effet.',403);
            if(($args['kind']??'')==='control'){if(($token['controlEffect']['id']??'')!==($args['effectId']??''))dsError('Ce contrôle a changé.');unset($token['controlEffect']);}
            elseif(($args['kind']??'')==='mark'){$marks=$token['predatoryMarks']??[];if(dsIndex($marks,$args['effectId']??'')<0)dsError('Cette lecture a changé.');$token['predatoryMarks']=array_values(array_filter($marks,static fn($m)=>$m['id']!==$args['effectId']));}
            else dsError('Cet effet ne peut pas être révoqué.',400);
        }unset($token);$result=['revoked'=>true];
    } elseif($command==='consumable.request'){
        $owner=ownedUnit($state,$actor,$args['characterId']??'');$token=dsToken($state,$owner,$args);dsTurn($state,$actor,$token);
        $ai=dsIndex($owner['abilities']??[],$args['abilityId']??'');$ability=$owner['abilities'][$ai]??[];$result=applicationRequestConsumableCraft($state,$store,$owner,$token,$ability,$context);
    } elseif($command==='craft.resolve'&&($store['craftRequests'][dsIndex($store['craftRequests'],$args['craftRequestId']??'')]['kind']??'')==='consumable'){
        if($actor['role']!=='gm')dsError('Seul le MJ peut valider cette fabrication.',403);$ri=dsIndex($store['craftRequests'],$args['craftRequestId']??'');if(($store['craftRequests'][$ri]['status']??'')!=='pending')dsError('Cette fabrication a déjà été traitée.');
        $result=applicationResolveConsumableCraft($state,$store,$ri,($args['approve']??false)===true,$context);
        if(!empty($result['itemIds'])){$r=$store['craftRequests'][$ri];$effects[]=['type'=>'consumable.crafted','abilityId'=>$r['ability']['id'],'sourceTokenId'=>$r['sourceTokenId'],'sceneId'=>$r['sceneId'],'craftRequestId'=>$r['id'],'visibility'=>($r['cast']['roll']['visibility']??'')==='gm'?'gm':'public'];}
    } elseif($command==='field.dispel'){
        if(($actor['role']??'')!=='gm')dsError('Seul le MJ peut dissiper cette zone.',403);
        $found=false;foreach($store['spellFields']??[]as$f)if($f['id']===($args['fieldId']??'')&&$f['sceneId']===$sceneId){$found=true;break;}if(!$found)dsError('Cette zone n’existe plus.',404);
        applicationEndSpellField($store,$args['fieldId'],$effects,$context['nowMs']??$context['now']??null);$result=['removed'=>true];
    } elseif($command==='condition.remove') {
        if($actor['role']!=='gm')dsError('Seul le MJ peut retirer cet effet.',403);
        $ci=dsIndex($store['timedConditions'],$args['conditionId']??'');
        if($ci<0||($store['timedConditions'][$ci]['sceneId']??'')!==$sceneId)dsError('Cet effet a déjà été retiré.');
        $condition=$store['timedConditions'][$ci];array_splice($store['timedConditions'],$ci,1);
        $store['pendingRolls']=array_values(array_filter($store['pendingRolls'],static fn($r)=>$r['type']!=='escape'||($r['effect']['conditionId']??'')!==$condition['id']));
        $effects[]=['type'=>'condition.expire','condition'=>$condition];$result=['removed'=>true];
    } elseif($command==='condition.escape') {
        $ci=dsIndex($store['timedConditions'],$args['conditionId']??'');
        if($ci<0||($store['timedConditions'][$ci]['sceneId']??'')!==$sceneId||($store['timedConditions'][$ci]['remainingTurns']??0)<=0||empty($store['timedConditions'][$ci]['escape']))dsError('Cette entrave ne permet plus de tentative de libération.');
        $condition=$store['timedConditions'][$ci];$ti=dsIndex($state['map']['tokens'],$condition['targetTokenId']);if($ti<0)dsError('Le pion entravé n’existe plus.');
        $token=$state['map']['tokens'][$ti];$owner=ownedUnit($state,$actor,unitIdForToken($token));dsTurn($state,$actor,$token);
        $clock = $state['initiative'];
        $combatId = $clock['combatId'] ?? '';
        $round = max(1, (int) ($clock['round'] ?? 1));
        $inCombat = ($clock['active'] ?? false) === true;
        $turn=$combatId.':'.($clock['turnSerial']??0).':'.$condition['remainingTurns'];
        if(($state['initiative']['active']??false)&&($state['initiative']['order'][$state['initiative']['currentIndex']]??'')!==$token['id'])dsError('La libération attend le tour du pion entravé.',403);
        if(($state['initiative']['active']??false)&&!empty($condition['escape']['atTurnStart'])&&(empty($condition['hasStarted'])||!empty($condition['escapeWindowClosed'])))dsError('Cette tentative est possible au début de votre prochain tour, avant toute action.');
        if (($condition['escapeAttemptTurn'] ?? '') === $turn
            || ($inCombat && ($condition['escapeAttemptCombatId'] ?? null) === $combatId
                && (int) ($condition['escapeAttemptRound'] ?? 0) >= $round))
            dsError('Une tentative de libération a déjà été faite pendant ce tour.');
        $index=max(0,($condition['initialTurns']??count($condition['escape']['penalties']))-$condition['remainingTurns']);
        $penalty=$condition['escape']['penalties'][min($index,count($condition['escape']['penalties'])-1)];
        $store['timedConditions'][$ci]['escapeAttemptTurn']=$turn;
        if ($inCombat) {
            $store['timedConditions'][$ci]['escapeAttemptCombatId'] = $combatId;
            $store['timedConditions'][$ci]['escapeAttemptRound'] = $round;
        }
        $cast=($context['roll'])($state,$owner,$token,$condition['escape']['statId'],$penalty,$condition['label'].' · Se libérer');
        if($cast['pendingGmApproval']??false)$store['pendingRolls'][]=['id'=>$id('validation'),'type'=>'escape','cast'=>$cast,'ownerId'=>$owner['id'],'tokenId'=>$token['id'],'sceneId'=>$sceneId,'effect'=>['conditionId'=>$condition['id']]];
        elseif($cast['success']){array_splice($store['timedConditions'],$ci,1);$effects[]=['type'=>'condition.expire','condition'=>$condition];}
        $result=['cast'=>$cast,'escaped'=>$cast['success']&&!($cast['pendingGmApproval']??false),'pendingValidation'=>($cast['pendingGmApproval']??false),'penalty'=>$penalty];
    } elseif($command==='craft.request') {
        $owner=ownedUnit($state,$actor,$args['characterId']??''); $ability=dsAbility($owner,$args['abilityId']??''); $definition=dsDefinition($ability['device']);
        if($definition['kind']!=='explosive') dsError('Cette compétence ne fabrique pas de bombes.',400);
        $quantity=dsAmount($args['quantity']??null,1); $reserved=0; foreach($store['craftRequests'] as $entry) if($entry['status']==='pending' && $entry['characterId']===$owner['id']) $reserved+=$entry['quantity'];
        if(dsBombCount($state,$store,$owner['id'])+$reserved+$quantity>$definition['maximumInventory']) dsError('Le nombre maximal de bombes dans cet inventaire est atteint.');
        $token=!empty($args['sourceTokenId'])?dsToken($state,$owner,$args):null;
        if($state['initiative']['active']??false){if(!$token)dsError('Placez votre personnage avant une fabrication en combat.');dsTurn($state,$actor,$token);}
        $cost=$quantity*$definition['craftManaCost'];$trial=$state;$trialOwner=$owner;dsPayPersonalMana($trial,$trialOwner,$cost);
        $request=['id'=>$id('craft'),'status'=>'pending','characterId'=>$owner['id'],'controllerAccountId'=>$owner['ownerPlayerId']?:$actor['id'],'ability'=>$ability,'sourceTokenId'=>$token['id']??'','sceneId'=>$sceneId,'quantity'=>$quantity,'cost'=>$cost,'requestedAt'=>$now];
        $store['craftRequests'][]=$request; $result=['craftRequestId'=>$request['id'],'pendingGmApproval'=>true,'quantity'=>$quantity,'manaCost'=>$cost];
    } elseif($command==='craft.resolve') {
        if($actor['role']!=='gm') dsError('Seul le MJ peut valider cette fabrication.',403);
        $i=dsIndex($store['craftRequests'],$args['craftRequestId']??''); if($i<0 || $store['craftRequests'][$i]['status']!=='pending') dsError('Cette fabrication a déjà été traitée.'); $request=&$store['craftRequests'][$i];
        if(($args['approve']??false)!==true) { $request['status']='rejected'; $result=['rejected'=>true]; }
        else {
            $owner=ownedUnit($state,$actor,$request['characterId']); $ability=$request['ability']; $definition=dsDefinition($ability['device']);
            if(dsBombCount($state,$store,$owner['id'])+$request['quantity']>$definition['maximumInventory']) dsError('L’inventaire a changé : le nombre maximal de bombes serait dépassé.');
            if(($request['sceneId']??$sceneId)!==$sceneId)dsError('La scène de cette fabrication a changé.');
            $token=!empty($request['sourceTokenId'])?dsToken($state,$owner,['sourceTokenId'=>$request['sourceTokenId']]):null;
            dsPayPersonalMana($state,$owner,$request['cost']); $state['items']=normalizeItemStore($state['items']??null); $existingTemplate=null;
            foreach($state['items']['templates'] as $template) if($template['kind']==='object' && ($template['sourceAbilityId']??'')===$ability['id'] && ($template['creatorCharacterId']??'')===$owner['id']) {$existingTemplate=$template;break;}
            $templateId=$existingTemplate['id']??$id('template');
            if($existingTemplate===null) $state['items']['templates'][]=['id'=>$templateId,'kind'=>'object','name'=>availableItemName($state['items'],$ability['name']),'description'=>'Bombe fabriquée et validée par le MJ.','image'=>'','sourceAbilityId'=>$ability['id'],'creatorCharacterId'=>$owner['id']]; $itemIds=[];
            for($n=0;$n<$request['quantity'];$n++) {
                $itemId=$id('item'); $itemIds[]=$itemId; $state['items']['instances'][]=['id'=>$itemId,'templateId'=>$templateId,'revision'=>1,'location'=>['kind'=>'inventory','characterId'=>$owner['id']]];
                dsAppend($store,['id'=>$id('device'),'revision'=>1,'status'=>'inventory','image'=>dsImage($ability['image']??''),'itemId'=>$itemId,'creatorCharacterId'=>$owner['id'],'controllerAccountId'=>$owner['ownerPlayerId'],
                    'sourceTokenId'=>'','abilityId'=>$ability['id'],'ability'=>$ability,'name'=>$ability['name'],'sceneId'=>$sceneId,'layerId'=>'ground','x'=>0,'y'=>0,'definition'=>$definition]);
            }
            $request['status']='approved'; $request['approvedAt']=$now; $result=['itemIds'=>$itemIds,'manaSpent'=>$request['cost']];
        }
    } elseif($command==='device.deploy') {
        $owner=ownedUnit($state,$actor,$args['characterId']??''); $token=dsToken($state,$owner,$args); dsTurn($state,$actor,$token);
        $ability=dsAbility($owner,$args['abilityId']??''); $definition=dsDefinition($ability['device']);
        dsAssertDeploymentLimit($store,$owner['id'],$ability);
        if($definition['kind']==='structure'){$variant=applicationQuoteStructureSize($definition,$args);$ability['restUseCost']=$variant['uses'];$ability['reusableInTurn']=false;foreach($store['devices'] as $d)if($d['creatorCharacterId']===$owner['id']&&$d['abilityId']===$ability['id']&&$d['status']==='preparing')dsError('Cette mise en place est déjà en cours.');}
        if($definition['kind']==='explosive') dsError('Utilisez la fabrication puis le lancement de la bombe.',400);
        foreach($store['pendingRolls'] as $entry) if(($entry['ownerId']??'')===$owner['id'] && ($entry['ability']['id']??'')===$ability['id']) dsError('Ce lancement attend déjà le MJ.');
        if($definition['kind']==='beam') {
            $participants=$args['participantCharacterIds']??[$owner['id']];
            if(!is_array($participants) || count($participants)<1 || count($participants)>30 || count(array_unique($participants))!==count($participants)) dsError('Choisissez des participants valides.',400);
            foreach($participants as $participant) ownedUnit($state,['role'=>'gm','id'=>$actor['id']],$participant);
            $mark=$args['mark']??[]; if(!dsNumber($mark['x']??null)||!dsNumber($mark['y']??null)||$mark['x']<0||$mark['x']>100||$mark['y']<0||$mark['y']>100||dsDistance($token,$mark,$state['map'])===0.0) dsError('Placez une marque valide pour le rayon.',400);
            $args['participantCharacterIds']=$participants;
        }
        $position=dsDeploymentPosition($state,$actor,$token,$definition,$args,$context);
        $stationaryLauncher=applicationIsStationaryLauncherAbility($ability);
        $castingAbility=$ability;
        if ($stationaryLauncher) {
            applicationStationaryLauncherCycle($state,$owner['id'],'placed');
            applicationStationaryLauncherFatigue($state,$owner,$token);
            $castingAbility=[...$ability,'fatigueCost'=>0];
        }
        $cast=($context['cast'])($state,$store,$owner,$token,$castingAbility,$args); persistUnitResources($state,$owner); $result=['cast'=>$cast];
        if($cast['pendingGmApproval']??false) $store['pendingRolls'][]=['id'=>$id('validation'),'type'=>'deploy','cast'=>$cast,'ownerId'=>$owner['id'],'tokenId'=>$token['id'],'ability'=>$ability,'args'=>$args,'sceneId'=>$sceneId];
        elseif($cast['success']) {
            $result['deviceId']=dsDeployment($state,$store,$actor,$owner,$token,$ability,$args,$position,$context,$effects)['id'];
            if ($stationaryLauncher) $result['cast']['fatigueGained']=XAR_STATIONARY_LAUNCHER_FATIGUE;
        }
    } elseif($command==='device.image') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'',false)];$holder=$device['ownerUnitId']??$device['creatorCharacterId'];
        if($device['definition']['kind']==='explosive') {
            if(in_array($device['status'],['inventory','awaiting-launch'],true)) {
                foreach($state['items']['instances']??[] as $item)if($item['id']===$device['itemId']&&$item['location']['kind']==='inventory'){$holder=$item['location']['characterId'];break;}
            } else $holder=$device['operatorCharacterId']??$device['creatorCharacterId'];
        }
        ownedUnit($state,$actor,$holder);
        if(!is_int($args['expectedRevision']??null)||$args['expectedRevision']!==$device['revision'])dsError('Ce dispositif a changé. Actualisez ses actions.');
        if($actor['role']!=='gm'&&($state['tacticalSync']['paused']??false))dsError('La table est temporairement verrouillée.',423);
        if(!is_string($args['image']??null)||$args['image']!==''&&dsImage($args['image'])==='')dsError('Importez une image du pion valide.',400);
        $device['image']=dsImage($args['image']);$device['imageCustomized']=$device['image']!=='';$device['revision']++;$result=['deviceId'=>$device['id'],'imageUpdated'=>true];
    } elseif($command==='device.mana.set') {
        if($actor['role']!=='gm')dsError('Seul le MJ peut modifier la réserve de mana d’un objet.',403);
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'',false)];
        if(!is_int($args['expectedRevision']??null)||$args['expectedRevision']!==$device['revision'])dsError('Ce dispositif a changé. Actualisez ses actions.');
        if(!dsNumber($device['mana']??null)||in_array($device['status'],['spent','stopped','failed'],true))dsError('Cet objet ne possède plus de réserve de mana modifiable.');
        if(!empty($device['itemId'])){
            $itemIndex=dsIndex($state['items']['instances']??[],$device['itemId']);
            if($itemIndex<0||in_array($state['items']['instances'][$itemIndex]['location']['kind']??'',['consumed','destroyed'],true))dsError('Cet exemplaire n’est plus disponible.');
        }
        $mana=$args['mana']??null;
        if(!dsNumber($mana)||$mana<0||$mana>1000000000)dsError('Renseignez une réserve de mana comprise entre 0 et 1 000 000 000.',400);
        $previousMana=$device['mana'];$device['mana']=$mana;$device['revision']++;
        $result=['deviceId'=>$device['id'],'mana'=>$mana,'previousMana'=>$previousMana];
    } elseif($command==='device.size') {
        if($actor['role']!=='gm')dsError('La taille des dispositifs est réservée au MJ.',403);
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'',false)];
        if(!is_int($args['expectedRevision']??null)||$args['expectedRevision']!==$device['revision'])dsError('Ce dispositif a changé. Actualisez ses actions.');
        $device['size']=normalizeItemSize($args['size']??null);$device['revision']++;$result=['deviceId'=>$device['id'],'size'=>$device['size']];
    } elseif($command==='device.move') {
        if($actor['role']!=='gm')dsError('Seul le MJ peut déplacer un dispositif posé.',403);
        $deviceId=$args['deviceId']??null;
        if(!is_string($deviceId)||$deviceId==='')dsError('Référence de dispositif invalide.',400);
        $device=&$store['devices'][dsDevice($store,$deviceId,false)];
        $kind=$device['definition']['kind'];
        $layer=$args['layerId']??null;
        $placed=physicalDevice($device)||$kind==='explosive'||$kind==='dome'&&($device['mode']??'')==='placed';
        if(!$placed||$device['status']!=='active'||!empty($device['controlOnly'])||($args['sceneId']??null)!==$device['sceneId']
            ||$layer!==($device['layerId']??'ground')||$layer!==($state['map']['activeLayerId']??'ground')){
            dsError('Ce dispositif n’est plus posé sur ce niveau.');
        }
        if(!is_int($args['expectedRevision']??null)||$args['expectedRevision']!==$device['revision'])dsError('Ce dispositif a changé. Actualisez ses actions.');
        $x=$args['x']??null;$y=$args['y']??null;
        if(!dsNumber($x)||!dsNumber($y)||$x<0||$x>100||$y<0||$y>100)dsError('Choisissez une position valide sur la carte.',400);
        if($kind==='beam'&&isset($device['mark']['x'],$device['mark']['y'])&&$device['mark']['x']==$x&&$device['mark']['y']==$y){
            dsError('Placez ce rayon à un point distinct de sa marque.',400);
        }
        $itemIndex=dsIndex($state['items']['instances']??[],$device['itemId']??'');
        $location=$state['items']['instances'][$itemIndex]['location']??null;
        $ground=($location['kind']??'')==='ground';
        if($itemIndex>=0){
            $sameGround=$ground&&($location['sceneId']??null)===$device['sceneId']&&($location['layerId']??null)===$layer;
            $consumedBomb=$kind==='explosive'&&($location['kind']??'')==='consumed';
            if(!$sameGround&&!$consumedBomb)dsError('L’exemplaire de ce dispositif a changé de place.');
        }
        $moved=$device['x']!=$x||$device['y']!=$y;
        if($moved){
            $device['x']=$x;$device['y']=$y;$device['revision']++;
            if($ground){
                $state['items']['instances'][$itemIndex]['location']['x']=$x;
                $state['items']['instances'][$itemIndex]['location']['y']=$y;
                $state['items']['instances'][$itemIndex]['revision']++;
            }
        }
        $result=['deviceId'=>$deviceId,'moved'=>$moved];
        unset($device);
    } elseif($command==='device.remove-token'||$command==='device.pack'&&($args['returnToCreator']??false)===true) {
        if($actor['role']!=='gm')dsError('Seul le MJ peut retirer un pion de dispositif ou le rendre à distance.',403);
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'',false)];
        if(!physicalDevice($device)||($device['definition']['canPack']??true)===false)dsError('Ce dispositif ne peut pas être récupéré.',400);
        if(!is_int($args['expectedRevision']??null)||$args['expectedRevision']!==$device['revision'])dsError('Ce dispositif a changé. Actualisez ses actions.');
        $owner=unitById($state,$device['creatorCharacterId']);
        $ii=dsIndex($state['items']['instances'],$device['itemId']??'');if($ii<0)dsError('L’exemplaire de ce dispositif est introuvable.',404);
        $item=&$state['items']['instances'][$ii];
        if($command==='device.remove-token'){
            if(!in_array($device['status'],['active','broken'],true)||$item['location']['kind']!=='ground')dsError('Ce pion est déjà retiré de la carte.');
            $device['detachedStatus']=$device['status'];$device['status']='detached';$device['revision']++;$item['revision']++;
            $result=['deviceId'=>$device['id'],'tokenRemoved'=>true];
        }else{
            if(!in_array($device['status'],['active','detached','broken'],true)||$item['location']['kind']!=='ground')dsError('Ce dispositif est déjà rangé ou n’est plus récupérable.');
            $broken=$device['status']==='broken'||($device['detachedStatus']??'')==='broken';
            $item['location']=['kind'=>'inventory','characterId'=>$owner['id']];$item['revision']++;
            $device['status']=$broken?'broken':'inventory';$device['ownerUnitId']=$owner['id'];$device['sourceTokenId']='';unset($device['detachedStatus']);$device['revision']++;
            rememberLinkedItemStock($state['items'],$owner,$item['templateId']);
            $result=['deviceId'=>$device['id'],'packed'=>true,'returnedToCreator'=>true];
        }
        unset($item,$device);
    } elseif($command==='device.pack'||$command==='device.place') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'',false)];$definition=dsDefinition($device['definition']);
        $itemIndex=dsIndex($state['items']['instances'],$device['itemId']??'');if($itemIndex<0)dsError('Cet objet n’existe plus.',404);
        $sourceIndex=dsIndex($state['map']['tokens'],$args['sourceTokenId']??'');
        $holder=$command==='device.place'?($state['items']['instances'][$itemIndex]['location']['characterId']??''):($sourceIndex>=0?unitIdForToken($state['map']['tokens'][$sourceIndex]):'');
        if($holder!==''&&$holder!==$device['creatorCharacterId'])dsError('Seul le créateur peut transporter ce dispositif.',403);
        $owner=ownedUnit($state,$actor,$holder?:($device['ownerUnitId']??$device['creatorCharacterId']));$token=dsToken($state,$owner,$args);
        if(!in_array($definition['kind'],['battery','launcher','beam'],true)||!$definition['canPack'])dsError('Ce dispositif ne peut pas être replié.',400);
        if(!is_int($args['expectedRevision']??null)||$args['expectedRevision']!==$device['revision'])dsError('Ce dispositif a changé. Actualisez ses actions.');
        if($actor['role']!=='gm'&&($state['tacticalSync']['paused']??false))dsError('La table est temporairement verrouillée.',423);
        dsTurn($state,$actor,$token);
        $handling=null;
        if($command==='device.pack') {
            if($device['status']!=='active')dsError('Ce dispositif est déjà replié ou indisponible.');
            dsReach($state,$token,$device);
            if(isset($context['direct'])&&!($context['direct'])($token,$device,$state['map']))dsError('Un mur empêche de récupérer le dispositif.');
            if($actor['role']!=='gm'&&isset($context['visible'])&&!($context['visible'])($device))dsError('Ce dispositif n’est pas visible.',403);
            $handling=applicationApplyStationaryLauncherHandling($state,$device,$owner,$token,false);
            $state['items']['instances'][$itemIndex]['location']=['kind'=>'inventory','characterId'=>$owner['id']];$state['items']['instances'][$itemIndex]['revision']++;
            synchronizeDeviceItemLocations($state,$device['itemId'],['unitId'=>$owner['id'],'tokenId'=>$token['id']]);$result=['deviceId'=>$device['id'],'packed'=>true];
        } else {
            if(!in_array($device['status'],['packed','inventory'],true)||$state['items']['instances'][$itemIndex]['location']['kind']!=='inventory'||$state['items']['instances'][$itemIndex]['location']['characterId']!==$owner['id'])dsError('Ce dispositif n’est plus dans cet inventaire.');
            if($definition['kind']==='beam'){
                $mark=$args['mark']??$device['mark'];
                if(!dsNumber($mark['x']??null)||!dsNumber($mark['y']??null)||$mark['x']<0||$mark['x']>100||$mark['y']<0||$mark['y']>100||$mark['x']==($args['x']??null)&&$mark['y']==($args['y']??null))dsError('Choisissez une marque distincte du dispositif.',400);
                $device['mark']=$mark;
            }
            $device=array_replace($device,dsPlacement($state,$actor,$token,$definition,$args,$context),['status'=>'active','sceneId'=>$sceneId,'sourceTokenId'=>$token['id']]);
            $handling=applicationApplyStationaryLauncherHandling($state,$device,$owner,$token,true);
            $state['items']['instances'][$itemIndex]['location']=['kind'=>'ground','sceneId'=>$sceneId,'layerId'=>$device['layerId'],'x'=>$device['x'],'y'=>$device['y']];$state['items']['instances'][$itemIndex]['revision']++;
            synchronizeDeviceItemLocations($state,$device['itemId'],['unitId'=>$owner['id'],'tokenId'=>$token['id']]);
            $result=['deviceId'=>$device['id'],'placed'=>true,'reused'=>true];
        }
        if ($handling!==null) $result['launcherHandling']=$handling;
    } elseif($command==='dome.mode') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'')];$definition=dsDefinition($device['definition']);
        $owner=ownedUnit($state,$actor,$device['creatorCharacterId']);$token=dsToken($state,$owner,$args);
        if($definition['kind']!=='dome'||!$definition['canSetDown'])dsError('Ce bouclier doit rester porté.',400);
        if(!is_int($args['expectedRevision']??null)||$args['expectedRevision']!==$device['revision'])dsError('Ce bouclier a changé. Actualisez ses actions.');
        if($device['sceneId']!==$sceneId)dsError('Ce bouclier appartient à une autre scène.');
        $mode=dsDomeMode($args,$definition);
        if($mode===($device['mode']??'carried'))dsError('Le bouclier est déjà dans cet état.');
        if($mode==='carried'){
            dsReach($state,$token,$device);
            if(isset($context['direct'])&&!($context['direct'])($token,$device,$state['map']))dsError('Un mur empêche de reprendre le bouclier.');
            if($actor['role']!=='gm'&&isset($context['visible'])&&!($context['visible'])($device))dsError('Ce bouclier n’est pas visible.',403);
        }
        $position=$mode==='carried'?['x'=>$token['x'],'y'=>$token['y'],'layerId'=>$token['layerId']??'ground']:dsPlacement($state,$actor,$token,$definition,$args,$context);
        $device=array_replace($device,$position,['mode'=>$mode,'sourceTokenId'=>$token['id']]);$device['revision']++;
        $result=['deviceId'=>$device['id'],'mode'=>$mode,'reused'=>true];
    } elseif($command==='battery.charge') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'')]; $owner=ownedUnit($state,$actor,$device['ownerUnitId']??$device['creatorCharacterId']); $token=dsToken($state,$owner,$args);
        if($device['definition']['kind']!=='battery') dsError('Ce dispositif ne possède pas de batterie.',400); dsTurn($state,$actor,$token); dsInteraction($state,$actor,$token,$device,$context);
        $spent=dsAmount($args['mana']??null,1); if($device['mana']+$spent*$device['definition']['chargeRatio']>1000000000) dsError('La batterie atteindrait sa limite.');
        dsResource($state,$owner,'mana',-$spent); $device['mana']+=$spent*$device['definition']['chargeRatio']; $device['revision']++; $result=['manaSpent'=>$spent,'batteryMana'=>$device['mana']];
    } elseif($command==='launcher.fire') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'')]; $owner=ownedUnit($state,$actor,$args['characterId']??''); $token=dsToken($state,$owner,$args);
        if($device['definition']['kind']!=='launcher') dsError('Ce dispositif ne peut pas tirer.',400);
        if($owner['id']!==$device['creatorCharacterId'])dsError('Ce lanceur est lié à son créateur. Une autre unité ne peut pas l’utiliser.',403);
        dsTurn($state,$actor,$token); dsInteraction($state,$actor,$token,$device,$context);
        foreach($state['map']['tokens']??[] as $candidate)if(($candidate['id']??'')===($args['targetTokenId']??'')&&unitIdForToken($candidate)===$owner['id'])dsError('Le tireur ne peut pas se prendre pour cible avec le lanceur.',400);
        if(!in_array($args['statId']??'', $device['definition']['firingStats'],true)) dsError('Choisissez une statistique de tir valide.',400);
        $spent=dsAmount($args['mana']??null,$device['definition']['infusion']['minimumMana']); $ammo=-1;
        if(($owner['resources']['maxMana']??0)<=0)dsError('Ce personnage doit posséder du mana pour utiliser le lanceur.');
        applicationAssertInfusionManaLimit($spent, $owner['resources']['maxMana']);
        foreach($state['items']['instances']??[] as $i=>$item) if($item['templateId']===$device['definition']['ammoTemplateId'] && $item['location']['kind']==='inventory' && $item['location']['characterId']===$device['creatorCharacterId']) {$ammo=$i;break;}
        if($ammo<0) dsError('Le créateur ne possède plus de carreau dans son inventaire.');
        dsPayPersonalMana($state,$owner,$spent);
        rememberLinkedItemStock($state['items'],unitById($state,$device['creatorCharacterId'],false),$state['items']['instances'][$ammo]['templateId']);
        $item=&$state['items']['instances'][$ammo]; $item['location']=['kind'=>'consumed','characterId'=>$device['creatorCharacterId']]; $item['revision']++;
        $effects[]=['type'=>'attack','sourceCharacterId'=>$owner['id'],'sourceTokenId'=>$token['id'],'targetTokenId'=>$args['targetTokenId']??'','statId'=>$args['statId'],'name'=>$device['name'],'projectile'=>$device['definition']['projectile'],'opposed'=>($args['opposed']??true)!==false,
            'rollMode'=>$args['rollMode']??'normal',
            'damageComponents'=>[['type'=>$device['definition']['damageType'],'formula'=>$device['definition']['damageFormula']],['type'=>'ignore','formula'=>(string)($spent*applicationPassiveInfusion($device['definition']['infusion'],$owner,$state)['ratio'])]],
            'manaSpent'=>$spent,'ammoItemId'=>$item['id'],'refundOnMiss'=>$device['definition']['infusion']['refundOnMiss'],'deviceId'=>$device['id']]; $result=['manaSpent'=>$spent,'ammoItemId'=>$item['id']];
    } elseif($command==='bomb.launch') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'',false)]; $owner=ownedUnit($state,$actor,$args['characterId']??''); $token=dsToken($state,$owner,$args);
        if($device['definition']['kind']!=='explosive'||$device['status']!=='inventory') dsError('Cette bombe n’est plus disponible.');
        $itemIndex=dsIndex($state['items']['instances']??[],$device['itemId']); $item=&$state['items']['instances'][$itemIndex];
        if($itemIndex<0 || $item['location']['kind']!=='inventory'||$item['location']['characterId']!==$owner['id']) dsError('Cet exemplaire n’est plus dans votre inventaire.'); dsTurn($state,$actor,$token);
        $delay=dsAmount($args['delay']??null,$device['definition']['minimumDelay']); if($delay>$device['definition']['maximumDelay']||!dsNumber($args['x']??null)||!dsNumber($args['y']??null)||$args['x']<0||$args['x']>100||$args['y']<0||$args['y']>100) dsError('Choisissez une position et un délai valides.',400);
        $cast=($context['cast'])($state,$store,$owner,$token,$device['ability'],$args,false); persistUnitResources($state,$owner); $result=['cast'=>$cast]; $item['location']=['kind'=>'consumed','characterId'=>$owner['id']]; $item['revision']++;
        if($cast['pendingGmApproval']??false) {$device['status']='awaiting-launch';$device['revision']++;$store['pendingRolls'][]=['id'=>$id('validation'),'type'=>'bomb','cast'=>$cast,'ownerId'=>$owner['id'],'tokenId'=>$token['id'],'deviceId'=>$device['id'],'ability'=>$device['ability'],'args'=>$args,'sceneId'=>$sceneId];}
        else dsCompleteBomb($device,$state,$token,$args,$cast['success']);
    } elseif($command==='dome.stop') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'')]; ownedUnit($state,$actor,$device['creatorCharacterId']); if($device['definition']['kind']!=='dome') dsError('Ce dispositif n’est pas un champ de protection.');
        $device['status']='stopped';$device['revision']++;$result=['stopped'=>true];
    } elseif($command==='beam.consent') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'')];$owner=ownedUnit($state,$actor,$args['characterId']??'');
        if($actor['role']==='gm'&&!empty($owner['ownerPlayerId'])&&$owner['ownerPlayerId']!==$actor['id']) dsError('Le propriétaire de cette fiche doit consentir lui-même.',403);
        $p=-1;foreach($device['participants']??[] as $i=>$entry) if($entry['characterId']===$owner['id']&&$entry['status']==='pending') {$p=$i;break;}
        if($p<0||$device['definition']['kind']!=='beam') dsError('Cette contribution n’est plus en attente.'); $participant=&$device['participants'][$p];
        if(($args['approve']??false)!==true) $participant['status']='rejected';
        else { $mana=max(0,min($owner['resources']['maxMana']??0,$owner['resources']['mana']));if(!dsNumber($mana)||$device['mana']+$mana>1000000000)dsError('La réserve de ce rayon dépasserait sa limite.');if(!dsNumber($args['expectedMana']??null)||(float)$args['expectedMana']!==(float)$mana) dsError('Le mana de la fiche a changé. Relisez la contribution avant de confirmer.'); dsResource($state,$owner,'mana',-$mana);$device['mana']+=$mana;$participant['status']='approved';$participant['mana']=$mana; }
        $device['waitingForConsent']=count(array_filter($device['participants'],static fn($entry)=>$entry['status']==='pending'))>0;$device['revision']++;
        if(!$device['waitingForConsent']){
            $clock=$state['initiative'];if($device['sceneId']!==$state['activeSceneId'])foreach($state['scenes']??[] as $scene)if(($scene['id']??'')===$device['sceneId']){$clock=$scene['combat']['initiative'];break;}
            $device['readyRound']=(int)($clock['round']??1)+$device['definition']['delayTurns'];
            dsSeedDeviceCycleClock($device, $clock);
        }$result=['consented'=>$participant['status']==='approved'];
    } elseif($command==='device.repair') {
        if($actor['role']!=='gm') dsError('Seul le MJ peut réactiver cet appareil.',403);$device=&$store['devices'][dsDevice($store,$args['deviceId']??'',false)];
        if($device['status']!=='broken') dsError('Cet appareil n’attend pas de réparation.');$device['status']='repaired';$device['revision']++;$result=['repaired'=>true];
    } elseif($command==='device.trigger') {
        $device=&$store['devices'][dsDevice($store,$args['deviceId']??'')];ownedUnit($state,$actor,$device['operatorCharacterId']??$device['creatorCharacterId']);
        if($state['initiative']['active']??false) dsError('Le déclenchement manuel est réservé au hors combat.');if($device['definition']['kind']!=='explosive') dsError('Ce dispositif n’est pas une bombe.');
        unset($device['cycleClock']);
        $effects[]=['type'=>'explosion','device'=>$device];$device['status']='spent';$device['revision']++;$result=['triggered'=>true];
    } elseif($command==='scene.advance') {
        if($actor['role']!=='gm')dsError('Seul le MJ peut avancer un tour hors combat.',403);
        if($state['initiative']['active']??false)dsError('Utilisez l’initiative pour avancer un tour en combat.');
        $advanced=applicationAdvanceDevices($state,$state['initiative'],[...$context,'manual'=>true]);$state=$advanced['state'];$store=&$state['devices'];$effects=[...$effects,...$advanced['effects']];$result=['advanced'=>true];
        foreach($state['actionTimers']??[] as $index=>$timer)if(($timer['sceneId']??'')===$sceneId&&($timer['readyRound']??0)>($state['initiative']['round']??1))$state['actionTimers'][$index]['readyRound']=max($state['initiative']['round']??1,$timer['readyRound']-1);
    } elseif($command==='opportunity.resolve') {
        if($actor['role']!=='gm')dsError('Seul le MJ peut autoriser une attaque d’opportunité.',403);
        $i=dsIndex($store['pendingRolls'],$args['validationId']??'');if($i<0||$store['pendingRolls'][$i]['type']!=='opportunity')dsError('Cette attaque d’opportunité a déjà été traitée.');
        $p=$store['pendingRolls'][$i];$si=dsIndex($state['map']['tokens'],$p['sourceTokenId']);$ti=dsIndex($state['map']['tokens'],$p['targetTokenId']);$source=$si>=0?$state['map']['tokens'][$si]:null;$target=$ti>=0?$state['map']['tokens'][$ti]:null;
        $passive=$source?applicationOpportunityPassive($source,$state):null;$weapon=$source?applicationOpportunityWeapon($source,$state):null;
        $live=applicationOpportunityIsLive($p,[...$state,'activeSceneId'=>$sceneId]);
        array_splice($store['pendingRolls'],$i,1);$result=['resolved'=>true,'approved'=>($args['approve']??false)===true&&(bool)$live,'obsolete'=>!$live];
        if($result['approved']){$stat=$args['statId']??$passive['statId'];if(!in_array($stat,dsStats(),true))dsError('Statistique de réaction invalide.',400);
            $effects[]=['type'=>'opportunity.attack','sceneId'=>$sceneId,'sourceTokenId'=>$source['id'],'targetTokenId'=>$target['id'],'attackId'=>$weapon['id'],'statId'=>$stat,'opposed'=>($args['opposed']??false)===true,'rollMode'=>$args['rollMode']??'normal','strikeTargetPosition'=>$p['strikeTargetPosition']??null];}
    } elseif($command==='roll.resolve') {
        if($actor['role']!=='gm') dsError('Seul le MJ peut traiter ce résultat remarquable.',403);$i=dsIndex($store['pendingRolls'],$args['validationId']??'');if($i<0) dsError('Ce résultat a déjà été traité.');
        $p=$store['pendingRolls'][$i];array_splice($store['pendingRolls'],$i,1);$owner=null;
        if(($args['approve']??false)!==true&&in_array($p['type'],['deploy','bomb','channel','luck','condition','escape'],true)){
            // Refusal must not depend on a unit that may have been removed meanwhile.
            if(in_array($p['type'],['bomb','channel','luck'],true)){
                $di=dsIndex($store['devices'],$p['deviceId']);
                if($di>=0){$store['devices'][$di]['status']=match($p['type']){'bomb'=>'failed','channel'=>'stopped','luck'=>'broken'};$store['devices'][$di]['revision']++;}
            }
            $result['resolved']=true;
        }else{
        if($p['type']!=='door-pick'&&($p['sceneId']??'')!==$sceneId)dsError('La scène de ce résultat a changé. Ouvrez sa scène avant de le valider.');
        if(!in_array($p['type'],['condition','door-pick'],true)){$owner=ownedUnit($state,$actor,$p['ownerId']);}
        $ti=dsIndex($state['map']['tokens'],$p['tokenId']);if($ti<0&&$p['type']!=='door-pick') dsError('Le pion de ce résultat n’existe plus.');$token=$ti<0?[]:$state['map']['tokens'][$ti];
        if($owner!==null&&unitIdForToken($token)!==$owner['id'])dsError('L’unité de ce résultat a changé. Refusez cette demande et préparez à nouveau l’action.');
        $success=($args['approve']??false)===true && $p['cast']['success'];
        if($p['type']==='door-pick'){$result=[...$result,...applicationResolveDoorPick($state,$p,($args['approve']??false)===true)];}
        elseif(in_array($p['type'],['deploy','bomb'],true)) {
            if($p['type']==='deploy'&&$success){
                $position=dsDeploymentPosition($state,$actor,$token,dsDefinition($p['ability']['device']),$p['args'],$context);
            }
            $finished=($context['finishCast'])($state,$owner,$token,$p['ability'],$p['cast'],$p['sceneId']);
            if($p['type']==='deploy'&&$success) {
                $stationaryLauncher=applicationIsStationaryLauncherAbility($p['ability']);
                $paid=$stationaryLauncher?max(0,(int)($p['cast']['fatigueGained']??0)):0;
                $result['deviceId']=dsDeployment($state,$store,$actor,$owner,$token,$p['ability'],$p['args'],$position,$context,$effects,$paid)['id'];
                if ($stationaryLauncher) $result['cast']=[...$finished,'fatigueGained'=>max($paid,XAR_STATIONARY_LAUNCHER_FATIGUE)];
            }
            if($p['type']==='bomb') dsCompleteBomb($store['devices'][dsDevice($store,$p['deviceId'],false)],$state,$token,$p['args'],$success);
            if($success&&!empty($finished['completionCueEventId'])&&!isset($result['cast']))$result['cast']=$finished;
        } elseif(in_array($p['type'],['channel','luck'],true)) { $device=&$store['devices'][dsDevice($store,$p['deviceId'],false)];if($p['type']==='luck')$device['status']=$success?'spent':'broken';elseif(!$success)$device['status']='stopped';$device['revision']++; }
        elseif($p['type']==='condition'){if(!empty($p['cast']['manualResistance'])&&($args['approve']??false)===true&&!is_bool($args['resisted']??null))dsError('Le MJ doit choisir si cette unité résiste au piège.',400);if(($args['approve']??false)===true)$effects[]=['type'=>'condition',...$p['effect'],'resisted'=>!empty($p['cast']['manualResistance'])?$args['resisted']:$p['cast']['success']];}
        elseif($p['type']==='escape'){$ci=dsIndex($store['timedConditions'],$p['effect']['conditionId']);if($ci>=0&&$success){$condition=$store['timedConditions'][$ci];array_splice($store['timedConditions'],$ci,1);$effects[]=['type'=>'condition.expire','condition'=>$condition];}}
        else dsError('Ce résultat n’est pas reconnu.');$result['resolved']=true;
        }
    } else dsError('Commande de dispositif inconnue.',400);
    if($maintainsDeviceItems)ensureDeviceItems($state,$id);
    if($maintainsDeviceItems&&isset($state['items'])) $state['items']=normalizeItemStore($state['items']);
    dsAssertItemLimits($state);
    $store['receipts'][]=['requestId'=>$args['requestId'],'actorId'=>$actor['id'],'role'=>$actor['role'],'signature'=>$signature,'result'=>$result,'at'=>$now];
    return ['state'=>$state,'effects'=>$effects,'result'=>$result];
}

function applicationAdvanceDevices(array $state,array $previous,array $context): array {
    [$from,$clock]=applicationInitiativeEffectClocks($previous,$state['initiative']);
    $advanced=applicationAdvanceDevicesForClock([...$state,'initiative'=>$clock],$from,$context,$previous);
    $advanced['state']['initiative']=$state['initiative'];
    return $advanced;
}
function applicationAdvanceElementalConditionSaves(array &$state,array $previous,array $current,array $context,array $effects): void
{
    if (!empty($context['manual']) || empty($current['active']) || ($current['turnsStarted']??true)!==true) return;
    $combatId=(string)($current['combatId']??'');
    if ($combatId==='' || (($previous['combatId']??'')===$combatId && ($previous['turnsStarted']??true)===true
        && ($current['turnSerial']??0)<=($previous['turnSerial']??0))) return;
    $sceneId=$state['activeSceneId'];
    $store=&$state['devices'];
    $round=max(1,(int)($current['round']??1));
    $clock=$store['elementalSaveTurns'][$sceneId]??[];
    if (($clock['combatId']??'')!==$combatId) $clock=['combatId'=>$combatId,'roundByHolder'=>[]];
    if (($current['rewoundTurnSerial']??null)===($current['turnSerial']??0)) {
        $previousRound=max(1,(int)($previous['round']??1));
        $reached=$round<$previousRound ? array_fill_keys($current['order']??[],$round) : [];
        foreach (array_slice($previous['order']??[],0,max(0,(int)($previous['currentIndex']??0)+1)) as $playedId)
            $reached[$playedId]=$previousRound;
        foreach ($state['map']['tokens'] as $played) if (isset($reached[$played['id']])) {
            $holder=applicationEnhancementHolder($played);
            $clock['roundByHolder'][$holder]=max($clock['roundByHolder'][$holder]??0,$reached[$played['id']]);
        }
        if ($clock['roundByHolder']!==[]) $store['elementalSaveTurns'][$sceneId]=$clock;
        return;
    }
    $tokenId=$current['order'][$current['currentIndex']??0]??'';
    $token=$tokenId!=='' ? ($state['map']['tokens'][dsIndex($state['map']['tokens'],$tokenId)]??null) : null;
    if ($token===null || applicationIsNonCombatant($token) || onlineManualDeath($token)) return;
    $holder=applicationEnhancementHolder($token);
    if (($clock['roundByHolder'][$holder]??0)>=$round) return;
    $characterId=applicationAbilityCastingOwner($token)['characterId'];
    $owner=$state['characters'][dsIndex($state['characters'],$characterId)]??$token;
    if (onlineManualDeath($owner)) return;
    $labels=normalizeOnlineConditions($owner['conditions']??[],$owner['condition']??'');
    $sameUnit=static fn(array $condition):bool=>($condition['sceneId']??'')===$sceneId
        && (($condition['targetTokenId']??'')===$tokenId || ($characterId!=='' && ($condition['targetCharacterId']??'')===$characterId));
    $timedLabels=[];
    foreach ($store['timedConditions'] as $condition)
        if ($sameUnit($condition) && ($condition['remainingTurns']??0)>0) $timedLabels[]=normalizeOnlineCondition($condition['label']??null);
    foreach ($effects as $effect) {
        $condition=$effect['condition']??[];
        if (($effect['type']??'')==='condition.expire' && !empty($condition['introduced']) && $sameUnit($condition)
            && !in_array($condition['label'],$timedLabels,true)) $labels=array_diff($labels,[$condition['label']]);
    }
    $groups=[];
    foreach ([...$labels,...$timedLabels] as $label) {
        $canonical=applicationElementalSavingConditionLabel($label);
        if ($canonical!==null) $groups[$canonical][$label]=true;
    }
    if ($groups===[]) return;
    $clock['roundByHolder']=array_intersect_key($clock['roundByHolder'],array_fill_keys(array_map('applicationEnhancementHolder',$state['map']['tokens']),true));
    $clock['roundByHolder'][$holder]=$round;
    $store['elementalSaveTurns'][$sceneId]=$clock;
    $resistanceTarget=applicationElementalResistanceTarget($token,$state,$sceneId,$owner);
    $recovered=[];
    foreach ($groups as $canonical=>$variants) {
        $save=applicationElementalConditionSave($resistanceTarget,$canonical,$context['elementalSaveDie']??null);
        if ($save===null) continue;
        applicationRecordElementalConditionSave($state,$owner,$sceneId,$canonical,$save,$token);
        if (!$save['success']) continue;
        $recovered[$canonical]=true;
        foreach (array_keys($variants) as $label) onlineDeviceCondition($state,$tokenId,$label,false);
    }
    if ($recovered!==[]) $store['timedConditions']=array_values(array_filter($store['timedConditions'],
        static fn(array $condition):bool=>!$sameUnit($condition)||!isset($recovered[applicationElementalSavingConditionLabel($condition['label']??null)])));
}
const DEVICE_MAX_CYCLE_ENTRIES = 2000;

function dsSeedDeviceCycleClock(array &$device, array $initiative): void {
    unset($device['cycleClock']);
    if (($initiative['active'] ?? false) !== true) return;
    $entered = array_unique([
        ...array_slice($initiative['order'] ?? [], 0, max(0, (int) ($initiative['currentIndex'] ?? 0) + 1)),
        ...($initiative['delayedTurnIds'] ?? []),
    ]);
    $device['cycleClock'] = [
        'combatId' => $initiative['combatId'] ?? '',
        'round' => max(1, (int) ($initiative['round'] ?? 1)),
        'entryTokenIds' => array_values(array_slice($entered, -DEVICE_MAX_CYCLE_ENTRIES)),
    ];
}

function dsCountDeviceCycleEntry(array &$device, array $previous, array $current, bool $rewound): bool {
    if (($device['cycleClock']['combatId'] ?? null) !== ($current['combatId'] ?? '')
        || !is_array($device['cycleClock']['entryTokenIds'] ?? null)) {
        // Older saves have no marker. Capture the turn about to be left,
        // including on a rewind, before allowing any entry to count again.
        dsSeedDeviceCycleClock($device, $previous);
    }
    $tokenId = $current['order'][$current['currentIndex'] ?? 0] ?? '';
    if ($rewound || $tokenId === '') return false;
    $clock = &$device['cycleClock'];
    $round = max(1, (int) ($current['round'] ?? 1));
    if ($round < $clock['round']) return false;
    if ($round > $clock['round']) {
        $clock['round'] = $round;
        $clock['entryTokenIds'] = [];
    }
    if (in_array($tokenId, $clock['entryTokenIds'], true)) return false;
    $clock['entryTokenIds'][] = $tokenId;
    if (count($clock['entryTokenIds']) > DEVICE_MAX_CYCLE_ENTRIES) array_shift($clock['entryTokenIds']);
    return true;
}

function applicationAdvanceDevicesForClock(array $state,array $previous,array $context,array $previousInitiative): array {
    $state['devices']=dsStore($state['devices']??null);$store=&$state['devices'];$current=$state['initiative'];$sceneId=$state['activeSceneId'];$effects=[];
    applicationAdvanceSpellFields($state,$previous,$context,$effects);
    $effects=[...$effects,...applicationAdvanceMetamorphoses($state,$previous,($context['manual']??false)===true)];
    $state['map']['tokens']=applicationAdvanceTacticalTokens($state['map']['tokens']??[],$previous,$current,($context['manual']??false)===true);
    if(($previous['active']??false)===true&&($current['active']??false)!==true){
        $state=applicationFinishCombatRounds($state,$sceneId,$previous);$store=&$state['devices'];
        unset($store['elementalSaveTurns'][$sceneId]);
        unset($store['poisonSaveTurns'][$sceneId]);
        if (empty($store['elementalSaveTurns'])) unset($store['elementalSaveTurns']);
        $stays = static fn(array $condition): bool => $condition['sceneId'] !== $sceneId || !empty($condition['drowPoisonStacks'])
            || in_array($condition['sourceAbilityId'] ?? '',
                ['ability-mania-experimental-mixture-petrification','ability-mania-experimental-mixture-lightning'], true);
        foreach($store['timedConditions'] as $condition)if(!$stays($condition))$effects[]=['type'=>'condition.expire','condition'=>$condition];
        $store['timedConditions']=array_values(array_filter($store['timedConditions'],$stays));
        $store['pendingRolls']=array_values(array_filter($store['pendingRolls'],static fn($p)=>($p['sceneId']??'')!==$sceneId||!in_array($p['type']??'',['condition','escape','opportunity'],true)));
        applicationAdvanceFixedStructures($state,$previous,$effects,$context);
        return ['state'=>$state,'effects'=>$effects];
    }
    $manual=($context['manual']??false)===true;
    if($manual){
        $store['manualTurns'][$sceneId]=($store['manualTurns'][$sceneId]??0)+1;
        $state['attackEnhancements']=applicationAdvanceAttackEnhancements($state['attackEnhancements']??[],$sceneId,$previous,$current,true);
        if(!empty($store['contactZones']))$store['contactZones']=applicationAdvanceContactZones($store['contactZones'],$sceneId,$previous,$current,['manual'=>true,'manualTurn'=>$store['manualTurns'][$sceneId]]);
    }
    if(empty($current['active']))applicationAdvanceFixedStructures($state,$previous,$effects,$context,$manual);
    if(!$manual&&(!($current['active']??false)||!($previous['active']??false)||($current['combatId']??'')!==($previous['combatId']??'')||($current['turnSerial']??0)<=($previous['turnSerial']??0))){
        applicationAdvanceElementalConditionSaves($state,$previous,$current,$context,$effects);
        return ['state'=>$state,'effects'=>$effects];
    }
    $serial = (int) ($current['turnSerial'] ?? 0);
    $rewound = !$manual && ($current['rewoundTurnSerial'] ?? null) === $serial;
    if (!$rewound) {
        $entering = $current['order'][$current['currentIndex'] ?? 0] ?? '';
        $leaving = $previous['order'][$previous['currentIndex'] ?? 0] ?? '';
        $currentRound = max(1, (int) ($current['round'] ?? 1));
        $previousRound = max(1, (int) ($previous['round'] ?? 1));
        $combatId = $current['combatId'] ?? '';
        foreach ($store['timedConditions'] as &$condition) {
            if ($condition['sceneId'] !== $sceneId) continue;
            if (($condition['clockCombatId'] ?? '') !== $combatId) {
                $condition['clockCombatId'] = $combatId;
                $condition['lastTurnSerial'] = -1;
                unset($condition['lastTargetRound'], $condition['startedTargetRound'], $condition['createdTargetRound']);
            }
            $tokenId = $condition['targetTokenId'];
            if (!$manual && ($condition['expiry'] ?? '') === 'end-next-turn') {
                $wasStarted = ($condition['hasStarted'] ?? false) === true;
                $startedRound = (int) ($condition['startedTargetRound'] ?? 0);
                if ($entering === $tokenId && $serial > (int) ($condition['createdTurnSerial'] ?? 0)
                    && $currentRound > max((int) ($condition['createdTargetRound'] ?? 0), $startedRound)) {
                    $condition['hasStarted'] = true;
                    $condition['startedTargetRound'] = $currentRound;
                    $condition['escapeWindowClosed'] = false;
                }
                if (!$wasStarted || $previousRound < $startedRound) continue;
            }
            if (!$manual && ($tokenId !== $leaving || (int) ($condition['lastTurnSerial'] ?? 0) >= $serial
                || (int) ($condition['lastTargetRound'] ?? 0) >= $previousRound)) continue;
            $condition['remainingTurns']--;
            $condition['lastTurnSerial'] = $serial;
            if (!$manual) $condition['lastTargetRound'] = $previousRound;
            if ($condition['remainingTurns'] <= 0) $effects[] = ['type'=>'condition.expire', 'condition'=>$condition];
        }
        unset($condition);
        $store['timedConditions'] = array_values(array_filter($store['timedConditions'], static fn($entry) => $entry['remainingTurns'] > 0));
    }
    applicationAdvanceElementalConditionSaves($state,$previous,$current,$context,$effects);
    if(!empty($current['active']))applicationAdvanceFixedStructures($state,$previous,$effects,$context,$manual);
    $channelCombatId = $current['combatId'] ?? '';
    $channelRound = max(1, (int) ($current['round'] ?? 1));
    $enteringTokenId = $current['order'][$current['currentIndex'] ?? 0] ?? '';
    foreach($store['devices'] as &$device) {
        if($device['status']!=='active'||$device['sceneId']!==$sceneId)continue;
        $owner=unitById($state,$device['creatorCharacterId'],false);$token=dsDeviceSource($state,$device);
        if($token)$device['sourceTokenId']=$token['id'];
        if($device['definition']['kind']==='dome'&&(!$owner||!$token||($owner['resources']['hp']??0)<=0||($owner['healthOverride']??'')==='dead'||($token['healthOverride']??'')==='dead')){$device['status']='stopped';$device['revision']++;continue;}
        $newChannelTurn = $token && $enteringTokenId === $token['id']
            && (($device['lastChannelCombatId'] ?? '') !== $channelCombatId
                || ((int) ($device['lastChannelRound'] ?? 0) < $channelRound && ($device['lastChannelTurn'] ?? null) !== $serial));
        if(!$rewound&&$device['definition']['kind']==='dome'&&$token&&($manual||$newChannelTurn)) {
            $device['activeTurns']++;$device['lastChannelTurn']=$serial;
            if(($device['mode']??'carried')!=='placed'){$device['x']=$token['x'];$device['y']=$token['y'];$device['layerId']=$token['layerId']??'ground';}
            $device['lastChannelCombatId']=$channelCombatId;
            if (!$manual) $device['lastChannelRound'] = $channelRound;
            $pending=false;foreach($store['pendingRolls'] as $entry)if(($entry['deviceId']??'')===$device['id']&&$entry['type']==='channel')$pending=true;
            if($device['activeTurns']+1>=$device['definition']['channelStartTurn']&&!$pending) {
                try {
                    dsPayPersonalMana($state,$owner,$device['definition']['channelManaCost']);$device['channelCount']++;
                    $cast=($context['roll'])($state,$owner,$token,$device['definition']['channelStatId'],-$device['channelCount']*$device['definition']['penaltyIncrement'],$device['name'].' · Canalisation');
                    if($cast['pendingGmApproval'])$store['pendingRolls'][]=['id'=>($context['id'])('validation'),'type'=>'channel','ownerId'=>$owner['id'],'tokenId'=>$token['id'],'sceneId'=>$sceneId,'deviceId'=>$device['id'],'cast'=>$cast];
                    elseif(!$cast['success'])$device['status']='stopped';
                }catch(RuntimeException $error){if($error->getCode()!==409)throw $error;$device['status']='stopped';}
            }$device['revision']++;
        }
        if(in_array($device['definition']['kind'],['explosive','beam'],true)){
            if($device['definition']['kind']==='beam'&&$device['waitingForConsent'])continue;
            if(!$manual&&!dsCountDeviceCycleEntry($device,$previousInitiative,$current,$rewound))continue;
            $cycle=max(1,count($current['order']??[]));$device['elapsedTicks']=($device['elapsedTicks']??0)+($manual?$cycle:1);
            if($device['elapsedTicks']<$cycle)continue;$device['elapsedTicks']-=$cycle;$device['elapsedTurns']=($device['elapsedTurns']??0)+1;
        }else continue;
        if($device['definition']['kind']==='explosive') {
            $device['remainingTurns']--;$device['lastTickRound']=$current['round']??1;$device['revision']++;
            if($device['remainingTurns']<=0){unset($device['cycleClock']);$effects[]=['type'=>'explosion','device'=>$device];$device['status']='spent';}
        }
        if($device['definition']['kind']==='beam'&&!$device['waitingForConsent']&&$device['elapsedTurns']>=$device['definition']['delayTurns']) {
            unset($device['cycleClock']);
            $effects[]=['type'=>'beam','device'=>$device];$device['status']='spent';$device['revision']++;
            foreach($state['items']['instances']??[] as $itemIndex=>$item)if($item['id']===($device['itemId']??'')){$state['items']['instances'][$itemIndex]['location']=['kind'=>'consumed','characterId'=>$device['creatorCharacterId']];$state['items']['instances'][$itemIndex]['revision']++;break;}
            $effects[]=['type'=>'beam.finish','deviceId'=>$device['id']];
        }
    }unset($device);return ['state'=>$state,'effects'=>$effects];
}

function applicationFinishBeam(array &$state,string $deviceId,array $context):void {
    $store=&$state['devices'];$device=&$store['devices'][dsDevice($store,$deviceId,false)];
    $owner=unitById($state,$device['creatorCharacterId'],false);$token=dsDeviceSource($state,$device);
    if(!$owner||!$token){$device['status']='broken';$device['revision']++;return;}
    $device['sourceTokenId']=$token['id'];$cast=($context['roll'])($state,$owner,$token,'luck',0,$device['name'].' · Lentille');
    if($cast['pendingGmApproval']||($cast['outcome']['threshold']??null)===null)$store['pendingRolls'][]=['id'=>($context['id'])('validation'),'type'=>'luck','ownerId'=>$owner['id'],'tokenId'=>$token['id'],'sceneId'=>$device['sceneId'],'deviceId'=>$device['id'],'cast'=>$cast];
    elseif(!$cast['success'])$device['status']='broken';$device['revision']++;
}
