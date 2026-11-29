<?php declare(strict_types=1);

use Nette\Bootstrap\Configurator;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

if (!class_exists(Nette\DI\SecretValue::class)) {
	Tester\Environment::skip('SecretValue requires nette/di 3.3.');
}


class Service
{
	public function __construct(
		public $arg,
	) {
	}
}


$tempDir = getTempDir();


test('secrets are supplied at runtime and merged with the configuration', function () use ($tempDir) {
	$container = (new Configurator)
		->setTempDirectory($tempDir)
		->addConfig(['parameters' => ['database' => ['host' => 'localhost']]])
		->addConfig(['services' => ['s' => ['create' => 'Service', 'arguments' => ['pwd=%database.password%']]]])
		->addSecrets(__DIR__ . '/files/vault.neon')
		->createContainer();

	Assert::same(['host' => 'localhost', 'password' => 'secret1'], $container->getParameter('database'));
	Assert::same(['secret2', 'secret3'], $container->getParameter('api')['keys']);
	Assert::same('pwd=secret1', $container->getService('s')->arg);
	Assert::same(['database.password', 'api.keys.0', 'api.keys.1'], $container->getSecretParameterNames());
	Assert::notContains('secret1', file_get_contents((new ReflectionClass($container))->getFileName()));
});


test('secrets override the configuration', function () use ($tempDir) {
	$container = (new Configurator)
		->setTempDirectory($tempDir)
		->addSecrets(__DIR__ . '/files/vault.neon')
		->addConfig(['parameters' => ['database' => ['password' => 'placeholder']]])
		->createContainer();

	Assert::same('secret1', $container->getParameter('database')['password']);
});


test('values are taken literally', function () use ($tempDir) {
	$container = (new Configurator)
		->setTempDirectory($tempDir)
		->addSecrets(__DIR__ . '/files/vault.literal.neon')
		->createContainer();

	Assert::same('@abc', $container->getParameter('at'));
	Assert::same('p%a%', $container->getParameter('percent'));
	Assert::same('p%%s', $container->getParameter('escaped'));
});


test('another value of a secret does not recompile the container', function () use ($tempDir) {
	$make = function (string $value) use ($tempDir) {
		$file = "$tempDir/vault-$value.neon";
		file_put_contents($file, "parameters:\n\tpassword: $value\n");
		return (new Configurator)
			->setTempDirectory($tempDir)
			->addSecrets($file)
			->createContainer();
	};

	$first = $make('a');
	$second = $make('b');
	Assert::same('a', $first->getParameter('password'));
	Assert::same('b', $second->getParameter('password'));
	Assert::same($first::class, $second::class);
});


test('a value that is not a scalar is rejected', function () {
	$file = __DIR__ . '/files/vault.entity.neon';
	Assert::exception(
		fn() => (new Configurator)->addSecrets($file),
		Nette\InvalidStateException::class,
		"Secret 'password' in file '$file' must be a scalar, enclose it in quotes.",
	);
});


test('a file without a map of parameters is rejected', function () use ($tempDir) {
	foreach (['secret', 'parameters: secret'] as $content) {
		$file = "$tempDir/vault-invalid.neon";
		file_put_contents($file, $content);
		Assert::exception(
			fn() => (new Configurator)->addSecrets($file),
			Nette\InvalidStateException::class,
			"File '$file' with secrets must contain a map in the section 'parameters'.",
		);
	}
});


test('a file with another section than parameters is rejected', function () {
	$file = __DIR__ . '/files/vault.invalid.neon';
	Assert::exception(
		fn() => (new Configurator)->addSecrets($file),
		Nette\InvalidStateException::class,
		"File '$file' with secrets may contain only the section 'parameters', found 'database'.",
	);
});
