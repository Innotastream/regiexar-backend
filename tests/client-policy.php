<?php

declare(strict_types=1);

// Execute the real release constants and policy gate, without routing or SQL.
$source = file_get_contents(__DIR__ . '/../api/v1/index.php');
if (!is_string($source)) throw new RuntimeException('Source API absente.');
$constantsStart = strpos($source, 'const XAR_API_HOST');
$constantsEnd = strpos($source, "date_default_timezone_set(");
$policyStart = strpos($source, 'function clientPolicy(');
$policyEnd = strpos($source, 'function databaseConnection(');
if ($constantsStart === false || $constantsEnd === false || $policyStart === false || $policyEnd === false) {
    throw new RuntimeException('Bornes des fonctions de production introuvables.');
}
eval(substr($source, $constantsStart, $constantsEnd - $constantsStart));
eval(substr($source, $policyStart, $policyEnd - $policyStart));

final class PolicyResponse extends RuntimeException
{
    public function __construct(public int $status, public array $body) { parent::__construct('HTTP ' . $status); }
}
function sendJson(int $status, array $body): never { throw new PolicyResponse($status, $body); }
function sendError(int $status, string $message, string $code = ''): never { sendJson($status, ['error' => $message, 'code' => $code]); }
function requestSessionToken(): string { return $_SERVER['HTTP_X_XAR_SESSION'] ?? ''; }
function checkPolicy(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
    $GLOBALS['checks'] = ($GLOBALS['checks'] ?? 0) + 1;
}

$currentVersion = '4.6.3';
$minimumVersion = $currentVersion;
$allowedVersions = [$currentVersion];
$policy = clientPolicy(['client' => ['enforce' => false, 'minimumVersion' => '1.0.0', 'latestVersion' => '99.0.0']]);
checkPolicy($policy['enforce'] === true && $policy['exactVersion'] === true, 'Le verrou de version doit être actif et exact.');
checkPolicy($policy['allowedVersions'] === [$policy['latestVersion']], 'Aucune version de transition ne doit être autorisée.');
checkPolicy($policy['minimumVersion'] === $currentVersion && $policy['latestVersion'] === $currentVersion, 'Le minimum doit être identique à la version annoncée.');
checkPolicy($policy['storeId'] === '9N5N5M67N704', 'Le Store reste inchangé.');
$manifest = json_decode(file_get_contents(__DIR__ . '/../manifest.json'), true, 512, JSON_THROW_ON_ERROR);
checkPolicy($manifest['allowedApplicationVersions'] === $policy['allowedVersions'], 'Le manifeste et la politique concordent.');
checkPolicy($manifest['minimumApplicationVersion'] === $policy['minimumVersion'], 'Le manifeste et la politique annoncent la même version minimale.');
checkPolicy($manifest['announcedApplicationVersion'] === $policy['latestVersion'] && $manifest['backendVersion'] === XAR_BACKEND_VERSION, 'Les versions annoncées concordent.');
checkPolicy($manifest['databaseSchemaVersion'] === XAR_DATABASE_SCHEMA_VERSION, 'Le manifeste correspond à la version réelle du schéma SQL.');
foreach (['/share/' . str_repeat('a', 22), '/share/' . str_repeat('a', 22) . '/image'] as $publicRoute) {
    checkPolicy(!routeRequiresSupportedClient($publicRoute), 'Les images volontairement publiées restent accessibles aux navigateurs sans en-tête client.');
}
foreach (['/api/v1/media/' . str_repeat('a', 24), '/api/v1/shared-media', '/api/v1/auth/login',
    '/share/' . str_repeat('a', 21), '/share/' . str_repeat('a', 22) . '/private', '/share/' . str_repeat('a', 22) . '/image/more'] as $privateRoute) {
    checkPolicy(routeRequiresSupportedClient($privateRoute), 'Aucune route privée ou suffixe inconnu ne bénéficie de l’exception de publication.');
}
foreach (['/api/v1/image-studio/auth/me', '/api/v1/image-studio/conversations', '/api/v1/auth/bootstrap', '/api/v1/auth/recover'] as $webRoute) {
    checkPolicy(!routeRequiresSupportedClient($webRoute), "La page web autonome reste disponible sur $webRoute.");
    $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = '4.6.2';
    checkPolicy(routeRequiresSupportedClient($webRoute), "Le client intégré est contrôlé sur $webRoute.");
    unset($_SERVER['HTTP_X_XAR_CLIENT_VERSION']);
}
foreach (['/api/v1/image-studio/regie/access', '/api/v1/image-studio/regie/jobs/claim', '/api/v1/image-studio/regie/status',
    '/api/v1/image-studio/regie/worker/heartbeat', '/api/v1/auth/me', '/api/v1/wallet', '/api/v1/session/events'] as $route) {
    checkPolicy(routeRequiresSupportedClient($route), "Version requise pour $route même sans session.");
}
$_SERVER['HTTP_X_XAR_SESSION'] = str_repeat('a', 43);
checkPolicy(routeRequiresSupportedClient('/api/v1/image-studio/conversations'), 'Le Studio intégré exige une version même avec une session.');
checkPolicy(!routeRequiresSupportedClient('/api/v1/auth/logout'), 'Une ancienne version peut encore se déconnecter.');
foreach (['gm', 'player'] as $mode) {
    $_SERVER['REQUEST_URI'] = '/api/v1/auth/login';
    $_SERVER['REQUEST_METHOD'] = 'POST';
    foreach ($allowedVersions as $version) {
        $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
        requireSupportedClient([]);
        checkPolicy(true, "$mode $version atteint la vérification des identifiants.");
    }
    foreach (['4.5.8', '4.5.9', '4.6.0', '4.6.1', '4.6.2', '4.6.3.0', '4.6.03', '4.6.2,4.6.3',
        '4.3.4', '4.4.0', '4.4.1', '4.4.2', '4.4.3', '4.4.4', '4.4.5', '4.4.6', '4.4.7', '4.4.8', '4.4.9', '4.4.10', '4.5.0', '4.5.1', '4.5.2',
        '4.5.0-beta', '4.5.1-beta', '4.5.2-beta', '4.5.3', '4.5.3-beta', '4.5.4', '4.5.4-beta', '4.5.5', '4.5.5-beta', '4.5.6', '4.5.6-beta', '4.5.7', '4.5.7-beta', '4.5.8-beta', '4.5.9-beta', '4.5.10', '4.6.0-beta', '4.6.1-beta', '4.6.2-beta', '4.6.3-beta', '4.6.4'] as $version) {
        $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
        try { requireSupportedClient([]); throw new RuntimeException("Version admise à tort : $version"); }
        catch (PolicyResponse $response) { checkPolicy($response->status === 426, "$mode $version doit être refusé."); }
    }
    foreach (['', '3.1.13', '3.2.9', '3.2.10', '3.2.11', '3.2.12', '3.2.13', '3.2.14', '3.2.15', '3.2.16', '3.2.17', '3.2.18', '3.2.19', '3.3.0', '3.3.1', '3.3.2', '3.3.3', '3.3.4', '3.3.5', '3.3.6', '3.3.7', '3.3.8', '3.3.9', '3.3.10', '3.3.11', '3.3.12', '3.4.0', '3.4.1', '3.4.2', '3.4.3', '3.4.4', '3.4.5', '3.4.6', '3.4.7', '3.4.8', '3.4.9', '3.4.10', '3.4.11', '3.4.12', '3.4.13', '3.4.14', '3.4.18', '3.4.19', '3.4.20', '3.4.21', '3.4.22', '3.5.0', '3.5.1', '3.5.2', '3.5.3', '3.5.4', '3.5.5', '3.5.6', '3.5.7', '3.5.8', '3.5.9', '3.5.10', '3.5.11', '3.5.12', '3.6.0', '3.6.1', '3.6.2', '3.6.4', '3.7.0', '3.7.1', '3.7.2', '3.7.3', '3.7.4', '3.7.5', '3.7.6', '3.7.7', '3.7.8', '3.7.9', '3.7.10', '3.7.11', '4.0.0', '4.0.1', '4.0.2', '4.0.3', '4.0.4', '4.1.0', '4.1.1', '4.2.0', '4.2.1', '4.2.2', '4.2.3', '4.2.4', '4.2.5', '4.2.6', '4.2.7', '4.2.8', '4.2.9', '4.2.10', '4.2.11', '4.3.0', '4.3.1', '4.3.2', '4.3.3', '4.3.5', '4.2.10-beta', '4.3.0-beta', '4.3.1-beta', '4.3.2-beta', '4.3.3-beta', '4.3.4-beta', '4.1.0-beta', '99.0.0', '3.4.0-beta', '3.4.0+local', '03.4.0', '3.3.11,3.4.0'] as $version) {
        $_SERVER['HTTP_X_XAR_CLIENT_VERSION'] = $version;
        try { requireSupportedClient([]); throw new RuntimeException("Version admise à tort : $version"); }
        catch (PolicyResponse $response) {
            checkPolicy($response->status === 426, "$mode $version doit être refusé.");
            checkPolicy($response->body['allowedVersions'] === $allowedVersions
                && $response->body['latestVersion'] === $currentVersion
                && $response->body['minimumVersion'] === $minimumVersion
                && $response->body['exactVersion'] === true
                && $response->body['code'] === 'client_update_required', 'Le refus décrit la mise à jour requise sans bloquer la santé publique.');
        }
    }
}
echo 'Politique cliente PHP : ' . $GLOBALS['checks'] . " contrôles réussis.\n";
