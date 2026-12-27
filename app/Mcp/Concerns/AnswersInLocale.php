<?php

declare(strict_types=1);

namespace App\Mcp\Concerns;

use App\Models\AthleteProfile;
use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\StringType;
use Illuminate\Support\Arr;
use Illuminate\Support\Traits\Localizable;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/**
 * The names of muscles and of kinds of session, in one language for a
 * whole conversation: a chat reads them from more than one tool, and the
 * athlete finds them on the drawn body as well.
 */
trait AnswersInLocale
{
    use Localizable;

    private function localeField(JsonSchema $schema): StringType
    {
        return $schema->string()->enum(AthleteProfile::LOCALES)
            ->description('The language of this conversation, for the names of the muscles. Without it, the one the athlete reads the dashboard in.');
    }

    /**
     * @template T of Response|ResponseFactory
     *
     * @param  Closure(): T  $answer
     * @return T
     */
    private function inLocale(Request $request, Closure $answer): Response|ResponseFactory
    {
        return $this->withLocale(Arr::first(
            [$request->get('locale'), $this->actingUser()->athleteProfile?->locale],
            fn (mixed $locale): bool => in_array($locale, AthleteProfile::LOCALES, true),
        ), $answer);
    }
}
