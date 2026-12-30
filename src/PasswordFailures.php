<?php

declare(strict_types=1);

namespace Igne\ErrorContract;

use Illuminate\Support\Facades\Validator as ValidatorFactory;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationRuleParser;
use Illuminate\Validation\Validator;

/**
 * Names what Laravel's `Password` rule failed an input on.
 *
 * The rule checks its requirements on a validator of its own and hands back only their messages,
 * so the validator of the request knows one failed rule, the class. Each requirement is a rule
 * Laravel names itself (`min`, `password.mixed`, `password.uncompromised`) and its message is the
 * one Laravel gives that rule. So a message is told by the rule whose message it is. Nothing is
 * checked again: no password is looked up a second time.
 */
final class PasswordFailures
{
    /**
     * The requirements the rule fails by a name of their own, which is the key of their message
     * (`validation.password.mixed`).
     */
    private const array REQUIREMENTS = [
        'password.letters',
        'password.mixed',
        'password.numbers',
        'password.symbols',
        'password.uncompromised',
    ];

    /**
     * Per message the rule can give the input: the rule Laravel names it by and its parameters.
     * The message of a rule object or a closure added with `Password::rules()` is not among them.
     *
     * @return array<string, array{0: string, 1: list<mixed>}>
     */
    public static function byMessage(Validator $validator, string $input): array
    {
        $named = [];

        foreach (self::rules($validator, $input) as [$rule, $parameters]) {
            // As the rule builds its own validator, so the message is word for word the same.
            $asLaravelSaysIt = ValidatorFactory::make($validator->getData(), [], $validator->customMessages, $validator->customAttributes);
            $asLaravelSaysIt->addFailure($input, $rule, $parameters);

            $named[$asLaravelSaysIt->errors()->first($input)] ??= [$rule, $parameters];
        }

        return $named;
    }

    /**
     * Every rule the `Password` rule of the input can fail it on: the rules it gives its own
     * validator (`string`, `min:8`, a rule added with `Password::rules()`), which the rule lists
     * itself, and its requirements.
     *
     * @return list<array{0: string, 1: list<mixed>}>
     */
    private static function rules(Validator $validator, string $input): array
    {
        $rules = array_map(static fn (string $requirement): array => [$requirement, []], self::REQUIREMENTS);

        foreach ($validator->getRules()[$input] ?? [] as $rule) {
            if (! $rule instanceof Password) {
                continue;
            }

            foreach ($rule as $own) {
                // A rule object or a closure added to the rule has no name to answer.
                if (is_string($own)) {
                    $rules[] = ValidationRuleParser::parse($own);
                }
            }
        }

        return $rules;
    }
}
