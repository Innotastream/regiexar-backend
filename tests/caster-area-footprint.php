<?php
declare(strict_types=1);
define('XAR_TACTICAL_FIXTURE_ONLY',true);
require __DIR__.'/tactical-lifecycle.php';
$map=['naturalWidth'=>1000,'naturalHeight'=>1000,'gridSize'=>50,'activeLayerId'=>'ground'];
foreach([20,40,150,300] as $size)foreach([false,true] as $grid){
    $map['grid']=$grid;
    $source=['id'=>'independent-clone','x'=>30,'y'=>50,'size'=>$size,'layerId'=>'ground'];
    $target=['id'=>'edge','x'=>30+(100+$size/2+20)/10,'y'=>50,'size'=>40,'layerId'=>'ground'];
    $outside=[...$target,'id'=>'outside','x'=>$target['x']+.001];
    $hidden=[...$target,'id'=>'hidden','hidden'=>true];$upper=[...$target,'id'=>'upper','layerId'=>'upper'];
    $tokens=[$target,$outside,$hidden,$upper];
    requireTactical(array_column(onlineDamageAreaTargets($tokens,$source,$map,2,true),'id')===['edge'],
        'Caster aura includes the touching edge, excludes the next point, hidden pawns and another floor.');
    requireTactical(onlineDamageAreaTargets([$target],$source,$map,2)===[],
        'An aimed circle keeps its fixed radius rather than inheriting a token footprint.');
}
$map['layers']['upper'] = ['naturalWidth'=>1000,'naturalHeight'=>1000,'gridSize'=>25];
$center = ['x'=>30,'y'=>50,'layerId'=>'upper'];
$source = [...$center,'id'=>'source','size'=>40];
$squareEdge = ['x'=>37,'y'=>50,'layerId'=>'upper','size'=>40,'id'=>'edge'];
$squareOutside = [...$squareEdge,'x'=>37.01,'id'=>'outside'];
$otherFloor = [...$squareEdge,'layerId'=>'ground','id'=>'other-floor'];
requireTactical(array_column(applicationSquareAreaTargets([$squareEdge,$squareOutside,$otherFloor],$center,$map,2),'id')===['edge'],
    'An upstairs square reaches the pawn edge using the upstairs grid even with ground active.');

$coneEdge = [...$squareEdge,'x'=>39];
$coneOutside = [...$coneEdge,'x'=>39.01,'id'=>'outside'];
$aim = [...$center,'x'=>50];
requireTactical(array_column(applicationConeAreaTargets([$coneEdge,$coneOutside,$otherFloor],$source,$aim,$map,2),'id')===['edge'],
    'An upstairs cone starts at the caster edge and advances two upstairs cells even with ground active.');

echo json_encode(['ok'=>true,'checks'=>$GLOBALS['checks']]),"\n";
