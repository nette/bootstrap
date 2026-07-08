<?php declare(strict_types=1);

use Nette\Bootstrap\Configurator;
use Nette\DI\DynamicValue;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

if (!class_exists(DynamicValue::class)) {
	Tester\Environment::skip('DynamicValue requires nette/di 3.3.');
}


$tempDir = getTempDir();


// value is supplied at runtime, never baked into the cached container, and does not recompile
test('value stays dynamic across the same cache', function () use ($tempDir) {
	$make = fn($value) => (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['x' => new DynamicValue($value)])
		->createContainer();

	$first = $make('a');
	$second = $make('b');

	Assert::same('a', $first->getParameter('x'));
	Assert::same('b', $second->getParameter('x'));
	Assert::same($first::class, $second::class); // same cache key => no recompilation
});


// cache key depends only on the marker position, not its value
test('cache key is stable regardless of the dynamic value', function () use ($tempDir) {
	$key = fn($value) => (new class extends Configurator {
		public function key(): array
		{
			return $this->generateContainerKey();
		}
	})
		->setTempDirectory($tempDir)
		->addStaticParameters(['x' => new DynamicValue($value)])
		->key();

	// the loader hashes the serialized key and DynamicValue serializes without its value
	Assert::same(serialize($key('a')), serialize($key('b')));
});


// a DynamicValue with a value behaves like addDynamicParameters()
test('parity with addDynamicParameters()', function () use ($tempDir) {
	$viaMarker = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['x' => new DynamicValue('val')])
		->createContainer();

	$viaDynamic = (new Configurator)
		->setTempDirectory($tempDir)
		->addDynamicParameters(['x' => 'val'])
		->createContainer();

	Assert::same('val', $viaMarker->getParameter('x'));
	Assert::same('val', $viaDynamic->getParameter('x'));
});


// static and dynamic parameters coexist in a single call
test('static parameter next to a dynamic one', function () use ($tempDir) {
	$container = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters([
			'static' => 'baked',
			'dyn' => new DynamicValue('runtime'),
		])
		->createContainer();

	Assert::same('baked', $container->getParameter('static'));
	Assert::same('runtime', $container->getParameter('dyn'));
});


// a DynamicValue without a value registers the name; missing runtime value resolves to null
test('DynamicValue without a value', function () use ($tempDir) {
	$configurator = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['secret' => new DynamicValue]);
	$container = $configurator->createContainer();
	Assert::null($container->getParameter('secret'));

	// the same class accepts the value supplied at runtime
	$class = $container::class;
	$supplied = new $class(['secret' => 'runtime']);
	Assert::same('runtime', $supplied->getParameter('secret'));
});


// a later static value overrides a previously marked dynamic parameter and vice versa
test('override determinism', function () use ($tempDir) {
	$staticWins = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['x' => new DynamicValue('dyn')])
		->addStaticParameters(['x' => 'static'])
		->createContainer();
	Assert::same('static', $staticWins->getParameter('x'));

	$dynamicWins = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['x' => 'static'])
		->addStaticParameters(['x' => new DynamicValue('dyn')])
		->createContainer();
	Assert::same('dyn', $dynamicWins->getParameter('x'));

	// a value-less marker followed by addDynamicParameters() supplies the value
	$supplied = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['x' => new DynamicValue])
		->addDynamicParameters(['x' => 'late'])
		->createContainer();
	Assert::same('late', $supplied->getParameter('x'));
});


// a nested marker keeps the sibling static and supplies the value at runtime under a dotted name
test('nested DynamicValue', function () use ($tempDir) {
	$container = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters([
			'db' => [
				'host' => 'localhost',
				'password' => new DynamicValue('secret'),
			],
		])
		->createContainer();

	Assert::same(['host' => 'localhost', 'password' => 'secret'], $container->getParameter('db'));

	// the value is not baked: the same class accepts a different runtime value
	$class = $container::class;
	$other = new $class(['db.password' => 'other']);
	Assert::same(['host' => 'localhost', 'password' => 'other'], $other->getParameter('db'));
});


// a value-less nested marker takes its value from addDynamicParameters() under the dotted name
test('nested DynamicValue without a value', function () use ($tempDir) {
	$container = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['db' => ['host' => 'localhost', 'password' => new DynamicValue]])
		->addDynamicParameters(['db.password' => 'late'])
		->createContainer();

	Assert::same(['host' => 'localhost', 'password' => 'late'], $container->getParameter('db'));
});


// later static value overrides a nested marker; merging an unrelated sibling keeps it dynamic
test('nested override determinism', function () use ($tempDir) {
	$staticWins = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['db' => ['password' => new DynamicValue('dyn')]])
		->addStaticParameters(['db' => ['password' => 'plain']])
		->createContainer();
	Assert::same(['password' => 'plain'], $staticWins->getParameter('db'));

	$merged = (new Configurator)
		->setTempDirectory($tempDir)
		->addStaticParameters(['db' => ['password' => new DynamicValue('dyn')]])
		->addStaticParameters(['db' => ['host' => 'localhost']])
		->createContainer();
	Assert::same(['password' => 'dyn', 'host' => 'localhost'], $merged->getParameter('db'));
});


// a marker under a key containing a dot would make the dotted address ambiguous
test('marker under a dotted key is forbidden', function () use ($tempDir) {
	Assert::exception(
		fn() => (new Configurator)
			->setTempDirectory($tempDir)
			->addStaticParameters(['a.b' => ['c' => new DynamicValue]])
			->createContainer(),
		Nette\InvalidStateException::class,
		"Dynamic parameter cannot be used under a key containing a dot ('a.b.c').",
	);
});
