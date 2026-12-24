<?php
// php php/tests/run.php   No key, no network, nothing to install: a small made-up API answers on this machine.
declare(strict_types=1);

use ApiHorseRacing\{ApiException, Client};

require __DIR__ . '/../src/ApiException.php';
require __DIR__ . '/../src/Client.php';

$bad = 0;
function check(string $what, bool $ok, string $more = ''): void
{
    global $bad;
    $bad += (int) !$ok;
    echo $ok ? 'ok    ' : 'BAD   ', $what, $ok ? '' : "  $more", "\n";
}
/** What the made-up API should answer to each call in turn: [status, body, headers]. */
function answers(array ...$list): void
{
    global $dir;
    file_put_contents("$dir/answers.json", json_encode($list));
    file_put_contents("$dir/calls.log", '');
}
function calls(): array
{
    global $dir;
    return array_map(fn($l) => json_decode($l, true), file("$dir/calls.log", FILE_IGNORE_NEW_LINES));
}
$dir = sys_get_temp_dir() . '/client-test-' . bin2hex(random_bytes(4));
mkdir($dir);
file_put_contents("$dir/api.php", <<<'API'
<?php
$list = json_decode(file_get_contents(__DIR__ . '/answers.json'), true);
$n = count(file(__DIR__ . '/calls.log'));
file_put_contents(__DIR__ . '/calls.log', json_encode(['uri' => $_SERVER['REQUEST_URI'], 'key' => $_SERVER['HTTP_X_API_KEY'] ?? '']) . "\n", FILE_APPEND);
[$status, $body, $headers] = $list[min($n, count($list) - 1)] + [200, '', []];
http_response_code($status);
header('Content-Type: application/json');
foreach ($headers as $h) {
    header($h);
}
echo is_string($body) ? $body : json_encode($body);
API);
$port = random_int(20000, 60000);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", "$dir/api.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}
$ok = fn(mixed $data, array $meta = []): array => [200, ['data' => $data, 'meta' => $meta], []];
$no = fn(int $status, string $code, array $more = [], array $headers = []): array => [$status, ['error' => ['code' => $code, 'message' => 'Made-up reason.'] + $more, 'meta' => ['request_id' => 'req_1']], $headers];
$api = new Client('test-key', "http://127.0.0.1:$port");

check('the usual address has no version in it, since every path does', !str_contains(Client::DEFAULT_BASE_URL, '/v1'));
answers($ok([['race_id' => 'rc_1']], ['plan' => 'free']));
$r = $api->resultsYesterday(['region' => 'GB', 'course' => null]);
check('data and meta both come back', $r['data'][0]['race_id'] === 'rc_1' && $r['meta']['plan'] === 'free');
check('the key goes in the header, empty filters are left out', calls()[0] === ['uri' => '/v1/results/yesterday?region=GB', 'key' => 'test-key'], json_encode(calls()));
(new Client('test-key', "http://127.0.0.1:$port/v1/"))->countries();
check('an address ending in /v1 works too', calls()[1]['uri'] === '/v1/countries');

// Every method against its line in the README.
preg_match_all('/^\| `(\w+)\(([^)]*)\)` \| `([^`]+)` \|/m', (string) file_get_contents(__DIR__ . '/../README.md'), $rows, PREG_SET_ORDER);
$wrong = [];
answers($ok([]));
foreach ($rows as [, $name, $args, $path]) {
    $api->$name(...array_fill(0, substr_count($args, '$') - 1, 'id 1'));
    $want = preg_replace('/\{\w+\}/', 'id%201', $path);
    if ((calls()[count(calls()) - 1]['uri'] ?? '') !== $want) {
        $wrong[] = $name;
    }
}
$public = array_diff(array_map(fn($m) => $m->name, (new ReflectionClass(Client::class))->getMethods(ReflectionMethod::IS_PUBLIC)), ['__construct', 'pages', 'get']);
check('every method calls the endpoint the README gives', !$wrong, implode(', ', $wrong));
check('every method is in the README: ' . count($rows), !array_diff($public, array_column($rows, 1)), implode(', ', array_diff($public, array_column($rows, 1))));

answers($ok([['n' => 1], ['n' => 2]], ['next_cursor' => 'abc']), $ok([['n' => 3]], ['next_cursor' => null]));
check('pages() goes through every page', array_column(iterator_to_array($api->pages('racesSearch', ['region' => 'GB']), false), 'n') === [1, 2, 3] && str_contains(calls()[1]['uri'], 'cursor=abc'));

answers([403, ['error' => ['code' => 'upgrade_required', 'message' => 'Made-up reason.', 'request_id' => 'req_1', 'doc_url' => 'https://apihorseracing.com/documentation']], []]);
try {
    $api->marketMovers();
    check('a refusal says why', false);
} catch (ApiException $e) {
    check('a refusal says why', $e->status === 403 && $e->errorCode === 'upgrade_required' && $e->requestId === 'req_1' && $e->getMessage() === 'Made-up reason.');
}
try {
    (new Client('k', 'http://127.0.0.1:1'))->countries();
    check('no connection at all', false);
} catch (ApiException $e) {
    check('no connection at all', $e->status === 0);
}

proc_terminate($server);
array_map('unlink', glob("$dir/*"));
rmdir($dir);
echo $bad ? "$bad did not pass\n" : "all passed\n";
exit($bad ? 1 : 0);
