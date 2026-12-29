#!/usr/bin/env php
<?php
/*
 * Puts the Dutch texts from nl/ into a copy of ITFlow.
 *
 *   php tools/translate.php extract <itflow-dir>          every text in scope, as JSON lines
 *   php tools/translate.php missing <itflow-dir>          texts in scope without a translation
 *   php tools/translate.php build   <itflow-dir> <report> translate the files in place, write a report
 *
 * PHP's own tokenizer tells text from code, so code is never searched and replaced. A text that
 * isn't translated stays English. See README.md for the files in nl/.
 */

const ROOT = __DIR__ . '/..';
const ATTRIBUTES = 'placeholder|title|aria-label|alt|data-bs-title|data-confirm-title|data-confirm-text|data-confirm-button|data-confirm';
// Calls whose strings are never read by a client: logging, SQL, matching, dates
const SKIP_CALLS = ['logaudit', 'logapp', 'error_log', 'mysqli_query', 'preg_match', 'preg_match_all', 'preg_replace', 'preg_replace_callback',
    'preg_split', 'date', 'gmdate', 'strtotime', 'explode', 'in_array', 'strpos', 'stripos', 'str_starts_with', 'str_ends_with', 'str_contains',
    'define', 'defined', 'function_exists', 'class_exists', 'ini_set', 'ini_get', 'header', 'modify', 'format', 'getenv', 'array_key_exists',
    'array_column', 'settingscolumnexists', 'staticfileurl', 'hash', 'hash_hmac', 'appnotify', 'throw', 'exception', 'runtimeexception',
    'setattribute', 'createfromformat', 'datetime', 'datetimezone', 'str_replace', 'array_diff', 'setcookie', 'numfmt_create',
    // The names of the [placeholders] in email wording, tables and types
    'emailtemplatevalues', 'getfieldbyid', 'billingrow', 'billingitems', 'billingtotals', 'billingnumber'];
// Array keys whose value is shown as text
const TEXT_KEYS = ['label', 'title', 'text', 'intro', 'after', 'kind', 'small', 'note', 'footnote', 'callout', 'message', 'head', 'preview', 'strong', 'thing', 'action', 'org', 'about', 'lead', 'subject', 'button', 'empty', 'hint', 'by'];

final class Translator
{
    public array $units = [];
    private string $file = '';
    private array $own = [];
    private array $sections = [];
    private bool $kept = false;

    public function __construct(private array $common, private array $files, private array $ignore, private array $dates, private array $keep) {}

    public function file(string $file, string $code): string
    {
        $this->file = $file;
        $this->sections = $this->files[$file] ?? [];
        $this->own = $this->sections[''] ?? [];
        return $this->php($code);
    }

    /** The translation of one text, or null. $strict: a word that may be a value in the code too - only from the file's own list. */
    private function lookup(string $text, string $context, bool $strict, int $line): ?string
    {
        $core = str_replace("\u{E010}", '\n', trim(preg_replace('/\s+/u', ' ', $text)));
        if (!preg_match('/\p{L}/u', preg_replace('/\{\d+\}|&[a-z#0-9]+;/i', '', $core))) {
            return null;
        }
        $nl = $this->own[$core] ?? ($strict ? null : ($this->common[$core] ?? null));
        $state = $nl !== null ? 'done' : (isset($this->ignore[$core]) ? 'ignored' : 'missing');
        $this->units[] = ['file' => $this->file, 'line' => $line, 'context' => $context, 'strict' => $strict, 'text' => $core, 'state' => $state];
        if ($nl === null) {
            return null;
        }
        // Every {n} exactly as often as in the original, and the same markup - or it stays English
        if (self::shape($core) !== self::shape($nl)) {
            fwrite(STDERR, "Placeholders or tags differ, skipped: $this->file: $core\n");
            $this->units[array_key_last($this->units)]['state'] = 'invalid';
            return null;
        }
        preg_match('/^\s*/u', $text, $before);
        preg_match('/\s*$/u', $text, $after);
        return $before[0] . str_replace('\n', "\u{E010}", $nl) . $after[0];
    }

    private static function shape(string $text): array
    {
        preg_match_all('/\{\d+\}|<[^>]*>|\[[A-Z][a-zA-Z]*(?: [A-Z][a-zA-Z]*)*\]/', $text, $m);
        sort($m[0]);
        return $m[0];
    }

    /** Text parts of HTML in $html, where "\u{E000}<n>\u{E001}" is an echo and "\u{E002}<n>\u{E003}" other code. */
    private function html(string $html, string $context, int $line): string
    {
        // A piece that starts or ends inside a tag
        $prefix = '';
        $gt = strpos($html, '>');
        $lt = strpos($html, '<');
        if ($context !== 'html' && $gt !== false && ($lt === false || $gt < $lt)) {
            $prefix = substr($html, 0, $gt + 1);
            $html = substr($html, $gt + 1);
        }
        $parts = preg_split('~(<(script|style)\b[^>]*>.*?</\2\s*>|<!--.*?-->|<[a-zA-Z/!][^>]*(?:>|$))~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE);
        $out = $prefix;
        $skip_name = false;
        foreach ($parts as $i => [$part, $offset]) {
            $at = $line + substr_count($html, "\n", 0, $offset);
            if ($i % 3 === 2 || $skip_name) {
                // With the script/style group preg_split gives its name as an extra piece
                $skip_name = false;
                if (preg_match('~^(script|style)$~i', $part)) {
                    continue;
                }
            }
            if ($part !== '' && $part[0] === '<' && preg_match('~^<[a-zA-Z/!]~', $part)) {
                if (preg_match('~^<(script|style)\b~i', $part)) {
                    $out .= $part;
                    $skip_name = true;
                    continue;
                }
                $out .= preg_replace_callback('~(\s(?:' . ATTRIBUTES . ')=")([^"]*)(")~', fn($m) => $m[1] . $this->run($m[2], 'attr', $at, true) . $m[3], $part);
                continue;
            }
            $out .= $this->run($part, $context, $at);
        }
        return $out;
    }

    private function run(string $text, string $context, int $line, bool $attribute = false): string
    {
        $out = '';
        foreach (preg_split('/(\x{E002}\d+\x{E003})/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $part) {
            if ($part === '' || preg_match('/^\x{E002}/u', $part)) {
                $out .= $part;
                continue;
            }
            $codes = [];
            $plain = preg_replace_callback('/\x{E000}\d+\x{E001}/u', function ($m) use (&$codes) {
                $codes[] = $m[0];
                return '{' . count($codes) . '}';
            }, $part);
            $nl = $this->lookup($plain, $context, false, $line);
            if ($nl !== null && $attribute) {
                $nl = str_replace('"', '&quot;', $nl);
            }
            $out .= $nl === null ? $part : preg_replace_callback('/\{(\d+)\}/', fn($m) => $codes[$m[1] - 1], $nl);
        }
        return $out;
    }

    /** One string from the code: $text with {n} for what is filled in. */
    private function string(string $text, string $context, bool $strict, int $line): string
    {
        // A '>' after a space is one in a sentence - "Admin > Settings"
        if (preg_match('/<[a-zA-Z\/!]|(?<! )>/', $text)) {
            $marked = preg_replace('/\{(\d+)\}/', "\u{E000}$1\u{E001}", $text);
            return preg_replace('/\x{E000}(\d+)\x{E001}/u', '{$1}', $this->html($marked, 'string-html', $line));
        }
        if (preg_match('/^\s*(SELECT|UPDATE|INSERT|DELETE|AND|OR|LEFT JOIN|WHERE|ORDER BY)\b/', $text)) {
            return $text;
        }
        return $this->lookup($text, $context, $strict, $line) ?? $text;
    }

    private function php(string $code): string
    {
        $tokens = PhpToken::tokenize($code);
        $count = count($tokens);
        $out = [];      // the code of each token, translated
        $calls = [];    // open brackets: the function called, or ''
        $before = fn($i, $n = 1) => self::neighbour($tokens, $i, -1, $n);
        $after = fn($i) => self::neighbour($tokens, $i, 1);
        $depth = 0;
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            // Words listed for one function count in that function alone
            if ($t->id === T_FUNCTION && $depth === 0 && ($name = $after($i)) && $name->id === T_STRING) {
                $this->own = ($this->sections[$name->text] ?? []) + ($this->sections[''] ?? []);
                $this->kept = in_array($name->text, $this->keep[$this->file] ?? [], true);
            } elseif ($t->text === '{' || $t->id === T_CURLY_OPEN || $t->id === T_DOLLAR_OPEN_CURLY_BRACES) {
                $depth++;
            } elseif ($t->text === '}' && --$depth === 0) {
                $this->own = $this->sections[''] ?? [];
                $this->kept = false;
            }
            if ($t->text === '(' || $t->text === '[') {
                $p = $before($i);
                $calls[] = $t->text === '(' && $p && $p->id === T_STRING ? strtolower($p->text) : '';
            } elseif ($t->text === ')' || $t->text === ']') {
                array_pop($calls);
            }
            $start = $i;
            if ($t->id === T_CONSTANT_ENCAPSED_STRING) {
                $quote = $t->text[0];
                $body = substr($t->text, 1, -1);
                $plain = $quote === "'" ? preg_replace("/\\\\([\\\\'])/", '$1', $body) : $body;
                $codes = [];
            } elseif ($t->id === ord('"')) {
                $quote = '"';
                $plain = '';
                $codes = [];
                $part = '';
                for ($i++; $tokens[$i]->id !== ord('"'); $i++) {
                    if ($tokens[$i]->id === T_ENCAPSED_AND_WHITESPACE) {
                        if ($part !== '') { $codes[] = $part; $plain .= '{' . count($codes) . '}'; $part = ''; }
                        $plain .= $tokens[$i]->text;
                    } else {
                        // Two variables side by side are two placeholders
                        if ($part !== '' && self::complete($part) && in_array($tokens[$i]->id, [T_VARIABLE, T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true)) {
                            $codes[] = $part; $plain .= '{' . count($codes) . '}'; $part = '';
                        }
                        $part .= $tokens[$i]->text;
                    }
                }
                if ($part !== '') { $codes[] = $part; $plain .= '{' . count($codes) . '}'; }
            } else {
                $out[$i] = $t->text;
                continue;
            }
            $source = implode('', array_map(fn($x) => $x->text, array_slice($tokens, $start, $i - $start + 1)));
            $out[$start] = $source;
            for ($k = $start + 1; $k <= $i; $k++) { $out[$k] = ''; }
            // A function in nl/keep.json stays as it is, dates too
            if ($this->kept) {
                continue;
            }

            $p = $before($start);
            $n = $after($i);
            // A date format, where it goes straight into date()
            if (end($calls) === 'date' && isset($this->dates[$plain])) {
                $out[$start] = $quote . $this->dates[$plain] . $quote;
                continue;
            }
            $compare = [T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL, T_IS_NOT_IDENTICAL, T_CASE, T_REQUIRE_ONCE, T_REQUIRE, T_INCLUDE, T_INCLUDE_ONCE];
            if (($p && in_array($p->id, $compare, true)) || ($n && in_array($n->id, $compare, true)) || array_intersect($calls, SKIP_CALLS)) {
                continue;
            }
            $strict = !str_contains(trim($plain), ' ');
            $context = 'string';
            if ($n && $n->id === T_DOUBLE_ARROW) {
                $context = 'key';
                $strict = true;
            } elseif ($p && $p->text === '[' && $n && $n->text === ']' && ($q = $before($start, 2)) && ($q->id === T_VARIABLE || in_array($q->text, [']', ')'], true))) {
                $context = 'index';
                $strict = true;
            } elseif ($p && $p->id === T_DOUBLE_ARROW && ($q = $before($start, 2)) && in_array(trim($q->text, "'\""), TEXT_KEYS, true)) {
                $context = 'label';
                $strict = false;
            }
            if ($context !== 'string' && $context !== 'label' && !preg_match('/^\p{Lu}/u', $plain)) {
                continue;
            }
            // Column names, classes, file names, icons
            if ($context !== 'label' && preg_match('/^[a-z0-9_\-.:\/#?&=]+$/', $plain) && !isset($this->own[trim($plain)])) {
                continue;
            }
            // A bare lower-case word is a value more often than a text - only as a choice (? 'day' : 'days') or with a space at an end
            if ($context === 'string' && preg_match('/^[\p{Ll}]+$/u', $plain) && !($p && in_array($p->text, ['?', ':'], true))) {
                continue;
            }
            $text = $quote === '"' ? str_replace(['\\"', '\\n'], ['"', "\u{E010}"], $plain) : $plain;
            $nl = $this->string($text, $context, $strict, $t->line);
            if ($nl === $text) {
                continue;
            }
            if ($quote === "'") {
                $out[$start] = "'" . str_replace(['\\', "'"], ['\\\\', "\\'"], $nl) . "'";
            } else {
                $nl = str_replace(['"', "\u{E010}"], ['\\"', '\\n'], $nl);
                $out[$start] = '"' . preg_replace_callback('/\{(\d+)\}/', fn($m) => isset($codes[$m[1] - 1]) ? $codes[$m[1] - 1] : $m[0], $nl) . '"';
            }
        }

        // The HTML of the page, with every piece of PHP in it as one mark
        $doc = '';
        $pieces = [];
        for ($i = 0; $i < $count; $i++) {
            if ($tokens[$i]->id === T_INLINE_HTML) {
                $doc .= $out[$i];
                continue;
            }
            $echo = $tokens[$i]->id === T_OPEN_TAG_WITH_ECHO;
            $piece = '';
            for (; $i < $count; $i++) {
                $piece .= $out[$i];
                if ($tokens[$i]->id === T_CLOSE_TAG) { break; }
            }
            $pieces[] = $piece;
            $doc .= ($echo ? "\u{E000}" : "\u{E002}") . (count($pieces) - 1) . ($echo ? "\u{E001}" : "\u{E003}");
            // Line numbers in the report stay right
        }
        return preg_replace_callback('/[\x{E000}\x{E002}](\d+)[\x{E001}\x{E003}]/u', fn($m) => $pieces[$m[1]], $this->html($doc, 'html', 1));
    }

    private static function complete(string $part): bool
    {
        return substr_count($part, '{') === substr_count($part, '}') && substr_count($part, '[') === substr_count($part, ']');
    }

    private static function neighbour(array $tokens, int $i, int $step, int $n = 1): ?PhpToken
    {
        for ($i += $step; isset($tokens[$i]); $i += $step) {
            if (!$tokens[$i]->isIgnorable() && --$n === 0) {
                return $tokens[$i];
            }
        }
        return null;
    }
}

function readJson(string $path): array
{
    return is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
}

/**
 * The texts of nl/texts/ - "English ¦ Dutch" a line. Those under "## file" are for that file alone, and under
 * "## file @one @two" for those functions in it.
 */
function readTexts(): array
{
    $common = $files = [];
    foreach (glob(ROOT . '/nl/texts/*.txt') as $path) {
        $file = '';
        $functions = [''];
        foreach (file($path, FILE_IGNORE_NEW_LINES) as $number => $line) {
            if (str_starts_with($line, '## ')) {
                $names = preg_split('/\s+@/', trim(substr($line, 3)));
                $file = array_shift($names);
                $functions = $names ?: [''];
            } elseif (trim($line) !== '' && $line[0] !== '#') {
                $pair = explode(' ¦ ', $line);
                if (count($pair) !== 2) {
                    fwrite(STDERR, basename($path) . ':' . ($number + 1) . ": expected 'English ¦ Dutch'\n");
                    exit(1);
                }
                if ($file === '') { $common[trim($pair[0])] = trim($pair[1]); } else { foreach ($functions as $function) { $files[$file][$function][trim($pair[0])] = trim($pair[1]); } }
            }
        }
    }
    return [$common, $files];
}

function scopeFiles(string $dir): array
{
    $files = [];
    foreach (readJson(ROOT . '/nl/scope.json')['files'] as $pattern) {
        foreach (glob("$dir/$pattern") as $path) {
            $files[] = substr($path, strlen($dir) + 1);
        }
    }
    return array_values(array_unique($files));
}

[$script, $command, $dir] = $argv + [1 => '', 2 => ''];
$dir = rtrim($dir, '/');
if (!in_array($command, ['extract', 'missing', 'build'], true) || !is_file("$dir/functions.php")) {
    fwrite(STDERR, "Usage: translate.php extract|missing|build <itflow-dir> [report]\n");
    exit(2);
}

[$common, $files] = getenv('NO_TEXTS') ? [[], []] : readTexts();
$translator = new Translator($common, $files, array_flip(readJson(ROOT . '/nl/ignore.json')), getenv('NO_TEXTS') ? [] : readJson(ROOT . '/nl/dates.json'), readJson(ROOT . '/nl/keep.json'));

$code_missed = [];
$changed = 0;
$code = getenv('NO_TEXTS') ? [] : readJson(ROOT . '/nl/code.json');
// Edits of one group only work together: all of them, or none
$groups_missed = [];
foreach ($code as $file => $edits) {
    $source = is_file("$dir/$file") ? file_get_contents("$dir/$file") : '';
    foreach ($edits as $edit) {
        if (isset($edit['group']) && substr_count($source, $edit['from']) !== ($edit['times'] ?? 1)) {
            $groups_missed[$edit['group']] = true;
        }
    }
}
foreach (array_unique(array_merge(scopeFiles($dir), array_keys($code))) as $file) {
    if (!is_file("$dir/$file")) {
        $code_missed[] = "$file: file is gone";
        continue;
    }
    $source = $new = file_get_contents("$dir/$file");
    // Exact pieces of code, for what a text alone can't do - each must be there as often as it says
    foreach ($code[$file] ?? [] as $edit) {
        $times = $edit['times'] ?? 1;
        if (isset($groups_missed[$edit['group'] ?? '']) || substr_count($new, $edit['from']) !== $times) {
            $code_missed[] = "$file: " . $edit['from'];
            continue;
        }
        $new = str_replace($edit['from'], $edit['to'], $new);
    }
    if (str_ends_with($file, '.php') && in_array($file, scopeFiles($dir), true)) {
        $new = $translator->file($file, $new);
    }
    if ($command === 'build' && $new !== $source) {
        file_put_contents("$dir/$file", $new);
        $changed++;
    }
}

if ($command !== 'build') {
    foreach ($translator->units as $unit) {
        if ($command === 'extract' || $unit['state'] === 'missing') {
            echo json_encode($unit, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
        }
    }
    exit;
}

$states = array_count_values(array_column($translator->units, 'state')) + ['done' => 0, 'missing' => 0, 'invalid' => 0];
$missing = [];
foreach ($translator->units as $unit) {
    if (in_array($unit['state'], ['missing', 'invalid'], true)) {
        $missing[$unit['file']][$unit['text']] = true;
    }
}
$report = "Vertaald: {$states['done']} teksten in $changed bestanden. Nog Engels: {$states['missing']}. Ongeldig: {$states['invalid']}.\n";
if ($code_missed) {
    $report .= "\n## Codestukken die niet meer passen\n\n" . implode('', array_map(fn($m) => "- `" . str_replace(["\n", '`'], [' ', "'"], $m) . "`\n", $code_missed));
}
foreach ($missing as $file => $texts) {
    $report .= "\n## $file\n\n" . implode('', array_map(fn($m) => "- " . str_replace(['<', '@'], ['&lt;', '&#64;'], $m) . "\n", array_keys($texts)));
}
file_put_contents($argv[3] ?? 'php://stdout', $report);
echo strtok($report, "\n"), "\n";
