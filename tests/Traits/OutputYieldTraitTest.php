<?php

namespace Dynamic\SiteTools\Tests\Traits;

use Dynamic\SiteTools\Tests\TestOnly\Traits\TraitSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use SilverStripe\Config\Transformer\PrivateStaticTransformer;
use SilverStripe\Control\Director;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Environment;
use SilverStripe\Dev\Deprecation;
use SilverStripe\Dev\SapphireTest;

/**
 * Class OutputYieldTraitTest
 *
 * Covers the 6.1.0 deprecation notices and the behaviour they wrap: YieldTrait's two methods still produce the
 * same key/value sequences (including for an empty list) and stay lazy about starting their argument, and
 * OutputTrait echoes unless enable_output is explicitly off.
 *
 * The notice-capturing helper below duplicates Dynamic\SiteTools\Tests\TestOnly\DeprecationNoticeCapture
 * (dynamic/silverstripe-site-tools#51); whichever of the two branches merges second should switch to that
 * shared helper.
 */
class OutputYieldTraitTest extends SapphireTest
{
    /**
     * The error handler withCapturedNotices() replaced, kept on the object so the closure below can reach it
     * without a two-parameter use() clause (phpcs requires one parameter per line in a multi-line one).
     *
     * @var callable|null
     */
    private $replacedNoticeHandler = null;

    /**
     * Pin SS_DEPRECATION_ENABLED for the duration of $callback.
     *
     * Deprecation::isEnabled() lets that variable override Deprecation::enable() - with it set falsy,
     * enable() is silently ignored and no notice is ever emitted - so a host exporting
     * SS_DEPRECATION_ENABLED=false, or a project's .env setting it so, would turn every notice assertion here
     * into a failure that has nothing to do with the code under test. Environment::getEnv() reads its own
     * static store before $_ENV, $_SERVER and getenv(), so pinning through Environment::setEnv() covers the
     * process environment and a .env file alike. getVariables()/setVariables() are its own backup-and-restore
     * pair (the same one SapphireTest uses) and put the store back afterwards.
     *
     * Deprecation::isEnabled() has a second gate - it returns false unless Director::isDev() - which is not
     * pinned here because it cannot move under SapphireTest: TestKernel's constructor pins the kernel's own
     * environment to "dev", and BaseKernel::getEnvironment() reads that property before SS_ENVIRONMENT_TYPE.
     * Pinning it through Environment::setEnv() would be a no-op for the same reason. That property belongs to
     * the test kernel rather than to anything in this module, so
     * testEnvironmentTypeDoesNotGateNoticesUnderTestKernel() is what pins it.
     *
     * @param callable $callback Work to run with notices enabled
     * @return mixed The callback's return value
     */
    private function withDeprecationEnvPinned(callable $callback): mixed
    {
        $saved = Environment::getVariables();
        Environment::setEnv('SS_DEPRECATION_ENABLED', '1');
        try {
            return $callback();
        } finally {
            Environment::setVariables($saved);
        }
    }

    /**
     * Run $callback with deprecation notices turned on and captured, then restore the previous Deprecation
     * state so later tests in the same process are unaffected.
     *
     * Deprecation buffers notices and emits them from a shutdown function, so they have to be flushed
     * (outputNotices()) while the handler below is still in place to be observable inside a test.
     *
     * Known limitation, shared with DeprecationNoticeCapture from #51: Deprecation::enable() also resets
     * Deprecation::$showNoReplacementNotices to false, and there is no accessor for that flag, so a caller
     * that had turned it on is not restored by the finally block. Only the test process is affected, since
     * notices are off by default. Restoring it would mean writing to framework private statics by reflection.
     *
     * The same applies to one corner of Deprecation::$currentlyEnabled: when the host already exports a truthy
     * SS_DEPRECATION_ENABLED, isEnabled() reports that variable and not the static flag, so $wasEnabled below
     * is true whatever the flag was, and the disable() in the finally block is skipped - leaving the flag true.
     * Nothing reads it while the variable stands, since the variable takes precedence for every later
     * isEnabled() call in the process; it would only surface if something cleared the variable afterwards.
     *
     * @param callable $callback Work to run. It is passed the running list of captured notices, which it may
     *                           take by reference to see what has been raised so far.
     * @return array List of captured E_USER_DEPRECATED messages
     */
    private function withCapturedNotices(callable $callback): array
    {
        $notices = [];
        // Read the prior state before the env pin: Deprecation::isEnabled() reports the pinned environment
        // rather than Deprecation::$currentlyEnabled once SS_DEPRECATION_ENABLED is set, so reading it inside
        // the pinned window would always say "was already enabled" and the disable() below would never run.
        $wasEnabled = Deprecation::isEnabled();
        return $this->withDeprecationEnvPinned(function () use ($callback, &$notices, $wasEnabled): array {
            Deprecation::enable();
            $handler = function (int $errno, string $errstr, string $errfile, int $errline) use (&$notices): bool {
                if ($errno === E_USER_DEPRECATED) {
                    $notices[] = $errstr;
                    return true;
                }
                // Hand anything else back to the handler this one replaced (PHPUnit's). Returning false instead
                // would route it to PHP's built-in handler, so a warning raised inside $callback would only be
                // printed rather than recorded against the test.
                if (is_callable($this->replacedNoticeHandler)) {
                    $previous = $this->replacedNoticeHandler;
                    return (bool) $previous($errno, $errstr, $errfile, $errline);
                }
                return false;
            };
            $this->replacedNoticeHandler = set_error_handler($handler);
            try {
                $callback($notices);
                Deprecation::outputNotices();
            } finally {
                restore_error_handler();
                $this->replacedNoticeHandler = null;
                if (!$wasEnabled) {
                    Deprecation::disable();
                }
            }
            return $notices;
        });
    }

    /**
     * Run $callback with PHP errors captured instead of reported, so a warning can be asserted on.
     *
     * @param callable $callback Work to run
     * @return array List of ["errno" => int, "errstr" => string] for every error raised
     */
    private function withCapturedErrors(callable $callback): array
    {
        $errors = [];
        $handler = function (int $errno, string $errstr) use (&$errors): bool {
            $errors[] = ['errno' => $errno, 'errstr' => $errstr];
            return true;
        };
        set_error_handler($handler);
        try {
            $callback();
        } finally {
            restore_error_handler();
        }
        return $errors;
    }

    /**
     * Assert that exactly one of the captured notices is the deprecation this test is about.
     *
     * Matching is by message rather than by counting everything captured, because outputNotices() flushes
     * whatever Deprecation had already buffered - so an unrelated deprecation raised earlier in the process
     * lands in this list too. CI has been observed to buffer one that the local DDEV run does not, which made
     * a bare count of the whole list environment-dependent. Filtering still pins the thing that matters: that
     * this call raised its own notice exactly once, naming itself.
     *
     * @param array $notices Messages captured by withCapturedNotices()
     * @param string $needle The "<Trait>::<method>() is deprecated." text the notice must contain
     */
    private function assertDeprecationNoticeRaised(array $notices, string $needle): void
    {
        $matching = array_values(array_filter($notices, function (string $notice) use ($needle): bool {
            return str_contains($notice, $needle);
        }));
        $this->assertCount(
            1,
            $matching,
            'Expected exactly one notice containing "' . $needle . '", got: ' . print_r($notices, true)
        );
        $this->assertStringContainsString(
            'Will be removed without equivalent functionality to replace it in a future major release.',
            $matching[0]
        );
    }

    /**
     * Deprecation::notice() de-duplicates by message within one flush, so each notice assertion gets its
     * own call. Global scope means the emitted message is exactly the text the trait passes - no "<caller> is
     * deprecated." prefix and no "Called from ..." suffix - which is what the assertion matches on. It also puts
     * the notice out of reach of the supported-module filter, which for a method-scope notice looks at the file
     * of the caller rather than at the deprecated method.
     */
    public function testOutputRaisesDeprecationNotice(): void
    {
        $subject = new TraitSubject();
        $notices = $this->withCapturedNotices(function () use ($subject) {
            ob_start();
            $subject->output('hello');
            ob_end_clean();
        });
        $this->assertDeprecationNoticeRaised($notices, 'OutputTrait::output() is deprecated.');
    }

    /**
     * Call output('hello') on $subject and return what it echoed, consuming the deprecation notice it raises.
     *
     * @param TraitSubject $subject
     * @return string
     */
    private function captureOutput(TraitSubject $subject): string
    {
        $output = '';
        $this->withCapturedNotices(function () use ($subject, &$output) {
            ob_start();
            $subject->output('hello');
            $output = ob_get_clean();
        });
        return $output;
    }

    /**
     * With nothing configured, output() echoes the string with the CLI line ending appended. This holds whether
     * the config manifest was built by this test run or was already cached by a non-test process.
     */
    public function testOutputEchoesByDefault(): void
    {
        $this->assertSame('hello' . PHP_EOL, $this->captureOutput(new TraitSubject()));
    }

    /**
     * The trait declares a default of true. The static is read through the framework's transformer so that the
     * null fallback in output() cannot hide a changed default when the cached config has no entry for the class.
     */
    public function testEnableOutputIsDeclaredTrue(): void
    {
        (new PrivateStaticTransformer([TraitSubject::class]))->transform(Config::modify());
        $this->assertTrue(TraitSubject::config()->get('enable_output'));
    }

    /**
     * An enable_output that resolves to null still echoes.
     *
     * SilverStripe caches config once for test and non-test processes, but only test processes include TestOnly
     * classes when building it. A cache written by sake therefore has no entry for TraitSubject, and the trait's
     * declared default is not found. Removing the key puts the config in that state whatever the cache holds.
     */
    public function testOutputEchoesWhenEnableOutputIsUnset(): void
    {
        Config::modify()->remove(TraitSubject::class, 'enable_output');
        $this->assertNull(
            TraitSubject::config()->get('enable_output'),
            'Precondition failed: enable_output must be unset for this test to cover the missing-config case.'
        );
        $this->assertSame('hello' . PHP_EOL, $this->captureOutput(new TraitSubject()));
    }

    /**
     * An explicit true echoes.
     */
    public function testOutputEchoesWhenEnableOutputIsTrue(): void
    {
        Config::modify()->set(TraitSubject::class, 'enable_output', true);
        $this->assertSame('hello' . PHP_EOL, $this->captureOutput(new TraitSubject()));
    }

    /**
     * An explicit false suppresses the echo - and disabling it is a clean no-op, not an error.
     */
    public function testOutputDoesNotEchoWhenOutputDisabled(): void
    {
        Config::modify()->set(TraitSubject::class, 'enable_output', false);
        $this->assertSame('', $this->captureOutput(new TraitSubject()));
    }

    /**
     * A private static of false suppresses the echo too. PHP does not let the class that uses the trait redeclare
     * the property with another value, so the declaration has to sit on a subclass. The subclass is anonymous and
     * so not in the class manifest; the framework's own transformer is run over it to read its statics into
     * config.
     */
    public function testOutputDoesNotEchoWhenSubclassStaticDisablesIt(): void
    {
        $subject = new class extends TraitSubject {
            /**
             * @var bool
             */
            private static $enable_output = false;
        };
        (new PrivateStaticTransformer([get_class($subject)]))->transform(Config::modify());
        $this->assertSame('', $this->captureOutput($subject));
    }

    /**
     * @return array One row per yield method: the method name and the notice text it must raise
     */
    public static function deprecatedMethodProvider(): array
    {
        return [
            'yieldSingle' => ['yieldSingle', 'YieldTrait::yieldSingle() is deprecated.'],
            'yieldKeyVal' => ['yieldKeyVal', 'YieldTrait::yieldKeyVal() is deprecated.'],
        ];
    }

    /**
     * Both yield methods raise their own notice, naming themselves, when called.
     */
    #[DataProvider('deprecatedMethodProvider')]
    public function testYieldMethodsRaiseDeprecationNotice(string $method, string $expected): void
    {
        $subject = new TraitSubject();
        $notices = $this->withCapturedNotices(function () use ($subject, $method) {
            $subject->$method(['a' => 'b']);
        });
        $this->assertDeprecationNoticeRaised($notices, $expected);
    }

    /**
     * The capture helper must leave Deprecation as it found it, or every later test in the same process
     * inherits enabled notices and the shutdown handler that prints them. This is what the pinning of
     * SS_DEPRECATION_ENABLED could silently break: while that variable is set, Deprecation::isEnabled() stops
     * reporting the static flag, so a "was it enabled before?" read taken inside the pinned window is always
     * true and nothing is ever put back.
     */
    public function testDeprecationEnabledStateIsRestoredAfterCapture(): void
    {
        $before = Deprecation::isEnabled();
        $subject = new TraitSubject();
        $this->withCapturedNotices(function () use ($subject) {
            ob_start();
            $subject->output('hello');
            ob_end_clean();
        });
        $this->assertSame($before, Deprecation::isEnabled());
    }

    /**
     * Pins the reason assertDeprecationNoticeRaised() matches notices by message instead of counting the whole
     * captured list: withCapturedNotices() flushes Deprecation's entire buffer, and that buffer is process-wide,
     * so a notice some earlier code in the same run had already buffered arrives in the list too. A bare count
     * of the list is therefore environment-dependent - CI has had a second notice buffered where a local run
     * had none, which failed a count-based assertion there while it passed here. This test reproduces the skew
     * in-process, so a later "simplification" back to assertCount(1, $notices) cannot slip through on a machine
     * that happens to have nothing else buffered.
     */
    public function testForeignBufferedNoticeDoesNotSkewTheNoticeAssertions(): void
    {
        $subject = new TraitSubject();
        $foreign = 'ForeignDeprecation::someMethod() is deprecated.';
        $notices = $this->withCapturedNotices(function () use ($subject, $foreign) {
            // Stands in for whatever else a CI job buffers before this class runs. Global scope for the same
            // two reasons as the notices under test: the message comes back exactly as written, and the
            // supported-module filter cannot see a caller to judge.
            Deprecation::notice('6.1.0', $foreign, Deprecation::SCOPE_GLOBAL);
            ob_start();
            $subject->output('hello');
            ob_end_clean();
        });

        // Precondition: the foreign notice really did land in the same captured list. Without this the test
        // would pass on a run where no second notice was ever captured, i.e. without testing the skew at all.
        $this->assertCount(
            1,
            array_values(array_filter($notices, function (string $notice) use ($foreign): bool {
                return str_contains($notice, $foreign);
            })),
            'Precondition failed: the unrelated notice was not captured alongside the one under test, got: '
            . print_r($notices, true)
        );

        // And the assertion helper still sees exactly one notice for the method under test, despite the list
        // holding at least two.
        $this->assertDeprecationNoticeRaised($notices, 'OutputTrait::output() is deprecated.');
    }

    /**
     * Deprecation::isEnabled() is gated on Director::isDev() as well as on SS_DEPRECATION_ENABLED, and this
     * class pins only the latter. That is safe only because of what SapphireTest boots: TestKernel's constructor
     * sets the kernel's own environment to "dev", and BaseKernel::getEnvironment() answers from that property
     * before it ever reads SS_ENVIRONMENT_TYPE - so the environment type cannot turn these notices off, and
     * pinning it through Environment::setEnv() would not work either. The guarantee belongs to the test kernel,
     * not to this module, so it is pinned here rather than assumed: if a future framework lets the environment
     * type through, this fails at the precondition every notice assertion quietly relies on, instead of as a
     * dozen unrelated notice failures.
     */
    public function testEnvironmentTypeDoesNotGateNoticesUnderTestKernel(): void
    {
        $this->assertTrue(
            Director::isDev(),
            'Deprecation emits notices only while Director::isDev() is true, and TestKernel no longer puts '
            . 'the PHPUnit process in dev.'
        );
        $saved = Environment::getVariables();
        Environment::setEnv('SS_ENVIRONMENT_TYPE', 'live');
        try {
            $this->assertTrue(
                Director::isDev(),
                'SS_ENVIRONMENT_TYPE must not be able to move the test kernel out of dev, or every notice '
                . 'assertion in this class becomes environment-dependent.'
            );
            $this->withDeprecationEnvPinned(function () {
                $this->assertTrue(Deprecation::isEnabled());
            });
        } finally {
            Environment::setVariables($saved);
        }
    }

    /**
     * A return type added to a trait method in a minor release is a fatal signature break for a subclass that
     * overrides the method without one, so the two public yield methods have to stay untyped even though they
     * now return a private generator rather than being generators themselves. Pinning that here so a later
     * "cleanup" that adds : \Generator cannot slip through as a style fix.
     */
    #[DataProvider('deprecatedMethodProvider')]
    public function testYieldMethodsDeclareNoReturnType(string $method): void
    {
        $this->assertFalse(
            (new \ReflectionMethod(TraitSubject::class, $method))->hasReturnType(),
            $method . '() must not gain a return type in a notice-only release.'
        );
    }

    /**
     * The notice is raised when the method is called, not when the returned generator is first iterated, and
     * the argument is still not started until iteration begins.
     */
    public function testNoticeFiresOnCallAndArgumentStaysLazy(): void
    {
        $subject = new TraitSubject();
        $list = new class (['a', 'b']) extends \ArrayIterator {
            /**
             * @var bool
             */
            public $started = false;

            public function rewind(): void
            {
                $this->started = true;
                parent::rewind();
            }
        };

        $raisedBeforeIteration = [];
        $notices = $this->withCapturedNotices(function (&$captured) use ($subject, $list, &$raisedBeforeIteration) {
            $generator = $subject->yieldSingle($list);
            $this->assertInstanceOf(\Generator::class, $generator);
            $this->assertFalse($list->started, 'The argument must not be iterated when the generator is created.');
            // Flush inside the capture window while only the call has happened: anything raised lazily, from
            // inside the generator body, cannot be in $captured at this point because nothing has iterated yet.
            Deprecation::outputNotices();
            $raisedBeforeIteration = $captured;
            $this->assertSame(['a', 'b'], iterator_to_array($generator));
        });

        // The call alone had already raised its notice, and iterating added nothing further to the count.
        $this->assertDeprecationNoticeRaised($raisedBeforeIteration, 'YieldTrait::yieldSingle() is deprecated.');
        $this->assertDeprecationNoticeRaised($notices, 'YieldTrait::yieldSingle() is deprecated.');
    }

    /**
     * yieldSingle() still yields the same values, in the same order.
     */
    public function testYieldSingleStillYieldsValues(): void
    {
        $subject = new TraitSubject();
        $result = [];
        $this->withCapturedNotices(function () use ($subject, &$result) {
            $result = iterator_to_array($subject->yieldSingle(['first', 'second', 'third']));
        });
        $this->assertSame(['first', 'second', 'third'], $result);
    }

    /**
     * yieldKeyVal() still yields the same keys and values, in the same order.
     */
    public function testYieldKeyValStillYieldsKeyValues(): void
    {
        $subject = new TraitSubject();
        $result = [];
        $this->withCapturedNotices(function () use ($subject, &$result) {
            $result = iterator_to_array($subject->yieldKeyVal(['one' => 1, 'two' => 2]));
        });
        $this->assertSame(['one' => 1, 'two' => 2], $result);
    }

    /**
     * An empty list is an empty generator for both methods, not an error.
     */
    public function testYieldMethodsOnEmptyListYieldNothing(): void
    {
        $subject = new TraitSubject();
        $single = null;
        $keyVal = null;
        $this->withCapturedNotices(function () use ($subject, &$single, &$keyVal) {
            $single = iterator_to_array($subject->yieldSingle([]));
            $keyVal = iterator_to_array($subject->yieldKeyVal([]));
        });
        $this->assertSame([], $single);
        $this->assertSame([], $keyVal);
    }

    /**
     * A non-iterable argument behaves exactly as it did before the notice was added: creating the generator
     * is silent, and iterating it raises the single PHP warning that foreach() always raises for an int,
     * rather than a new exception type. The outer notice capture only exists so the notices these calls raise
     * are consumed here instead of being flushed by a later test.
     */
    public function testYieldMethodsOnNonIterableWarnOnlyOnIteration(): void
    {
        $subject = new TraitSubject();
        $this->withCapturedNotices(function () use ($subject) {
            foreach (['yieldSingle', 'yieldKeyVal'] as $method) {
                $creationErrors = $this->withCapturedErrors(function () use ($subject, $method) {
                    $this->assertInstanceOf(\Generator::class, $subject->$method(1));
                });
                $this->assertSame([], $creationErrors, $method . ' must not warn when the generator is created.');

                $iterationErrors = $this->withCapturedErrors(function () use ($subject, $method) {
                    $this->assertSame([], iterator_to_array($subject->$method(1)));
                });
                $this->assertCount(1, $iterationErrors);
                $this->assertSame(E_WARNING, $iterationErrors[0]['errno']);
                $this->assertStringContainsString(
                    'argument must be of type array|object',
                    $iterationErrors[0]['errstr']
                );
            }
        });
    }
}
