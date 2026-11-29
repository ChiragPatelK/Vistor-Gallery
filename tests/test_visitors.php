<?php
declare(strict_types=1);

/**
 * Tests for the pure name, PIN and helper functions. No database is needed.
 * Run with: php tests/test_visitors.php
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/visitors.php';

$rules = fixed_rules();

// ---------------------------------------------------------------------------
test_section('clean_name and name_key (V2)');

test_same('Aisha Khan', clean_name("  Aisha    Khan \t"), 'trims and collapses extra spaces');
test_same('aisha khan', name_key('  AISHA   khan '), 'the key ignores capitals and extra spaces');
test_same(name_key('Aisha Khan'), name_key(' aisha  KHAN'), 'two spellings of one name give the same key');
test_same('josé', name_key('JOSÉ'), 'non-English letters are lower cased correctly');
test_ok(name_key('Jose') !== name_key('José'), 'accents are kept, so Jose and José are different names');

// ---------------------------------------------------------------------------
test_section('validate_person_name (V6)');

test_same(null, validate_person_name('Aisha', 'The name', $rules), 'a normal name is accepted');
test_same(null, validate_person_name("Mary-Jane O'Neil", 'The name', $rules), 'hyphens and apostrophes are accepted');
test_same(null, validate_person_name('Zoë 2', 'The name', $rules), 'letters from other languages and digits are accepted');
test_ok(validate_person_name('A', 'The name', $rules) !== null, 'a 1 character name is rejected');
test_ok(validate_person_name(str_repeat('a', 31), 'The name', $rules) !== null, 'a 31 character name is rejected');
test_same(null, validate_person_name(str_repeat('a', 30), 'The name', $rules), 'a 30 character name is accepted');
test_ok(validate_person_name('<b>Bob</b>', 'The name', $rules) !== null, 'HTML characters are rejected');
test_ok(validate_person_name('-Bob', 'The name', $rules) !== null, 'a name cannot start with a hyphen');
test_ok(validate_person_name('Bob;DROP', 'The name', $rules) !== null, 'a semicolon is rejected');

// ---------------------------------------------------------------------------
test_section('is_valid_pin (V1)');

test_ok(is_valid_pin('1234', $rules), 'four digits are accepted');
test_ok(is_valid_pin('0000', $rules), 'a PIN may start with zero');
test_ok(!is_valid_pin('123', $rules), 'three digits are rejected');
test_ok(!is_valid_pin('12345', $rules), 'five digits are rejected');
test_ok(!is_valid_pin('12a4', $rules), 'letters are rejected');
test_ok(!is_valid_pin('12 4', $rules), 'spaces are rejected');
test_ok(!is_valid_pin('', $rules), 'an empty PIN is rejected');

// ---------------------------------------------------------------------------
test_section('helpers');

test_same('&lt;script&gt;&amp;&quot;&#039;', e('<script>&"\''), 'e() escapes HTML');
test_same('', e(null), 'e() turns null into an empty string');
test_same('less than a minute', describe_wait(30), 'describe_wait for under a minute');
test_same('1 minute', describe_wait(60), 'describe_wait for exactly a minute');
test_same('2 minutes', describe_wait(61), 'describe_wait rounds up');
test_same('10 minutes', describe_wait(600), 'describe_wait for the cooldown');
test_same('x', input_string(['a' => 'x'], 'a'), 'input_string reads a string');
test_same('', input_string(['a' => ['x']], 'a'), 'input_string ignores arrays');
test_same('', input_string([], 'a'), 'input_string ignores missing keys');

test_finish();
