<?php

namespace App\Http\Controllers;

use App\Garmin\GarminData;
use App\Mcp\ConnectorAddress;
use App\Models\ConnectorGuideline;
use App\Models\ConnectorSettings;
use App\Models\McpToolCall;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Laravel\Passport\Passport;

/**
 * The AI connector page: what the assistant may read and do, and the
 * disconnect that revokes it.
 */
class ConnectController extends Controller
{
    public function __construct(private GarminData $garmin) {}

    public function connect(Request $request): View
    {
        $user = $request->user();
        $mcpUrl = ConnectorAddress::url();

        return view('connect', [
            'lastFetch' => $this->garmin->latestFetch(),
            'settings' => ConnectorSettings::for($user),
            'guidelines' => ConnectorGuideline::for($user)->active()->orderBy('id')->get(),
            'mcpUrl' => $mcpUrl,
            'claudeAddUrl' => ConnectorAddress::claudeAddUrl($mcpUrl),
            'clients' => $this->clients($user),
        ]);
    }

    /**
     * Every AI app that can still act for this user, and when it last did;
     * null for one that has not been used yet.
     *
     * Told apart by name: an app registers itself anew each time it is
     * connected, so one of them can stand behind several OAuth clients.
     *
     * @return Collection<string, Carbon|null>
     */
    private function clients(User $user): Collection
    {
        $lastUsed = McpToolCall::for($user)
            ->where('transport', 'web')
            ->groupBy('client')
            ->selectRaw('client, max(created_at) as created_at')
            ->pluck('created_at', 'client');

        return $user->liveTokens()->with('client')->get()
            ->pluck('client.name')
            ->sort()
            ->mapWithKeys(fn (string $name): array => [$name => $lastUsed->get($name)]);
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $client = $request->validate(['client' => ['nullable', 'string', 'max:255']])['client'] ?? null;

        // Revoking both token kinds is the whole disconnect: the
        // connector cannot call (access) and cannot come back on its
        // own (refresh). Only this user's tokens: a disconnect is a
        // personal decision, not an installation-wide kill switch. The
        // OAuth client rows stay; reconnecting re-registers or reuses
        // them. Without a name it is every app at once.
        $tokens = $request->user()->tokens()
            ->when($client !== null, fn (Builder $tokens): Builder => $tokens->whereRelation('client', 'name', $client));

        Passport::refreshToken()->newQuery()
            ->whereIn('access_token_id', $tokens->clone()->select('id'))
            ->update(['revoked' => true]);
        $tokens->update(['revoked' => true]);

        return redirect()->route('connect')->with('disconnected', $client === null
            ? __('Disconnected, every access token revoked')
            : __(':client is disconnected', ['client' => $client]));
    }

    public function updatePermissions(Request $request): RedirectResponse
    {
        ConnectorSettings::for($request->user())->update([
            'share_health_data' => $request->boolean('share_health_data'),
            'share_body_metrics' => $request->boolean('share_body_metrics'),
            'allow_symptoms' => $request->boolean('allow_symptoms'),
            'allow_refresh' => $request->boolean('allow_refresh'),
            'allow_feedback' => $request->boolean('allow_feedback'),
        ]);

        return redirect()->route('connect')->with('permissions_saved', true);
    }

    public function deleteGuideline(Request $request, ConnectorGuideline $guideline): RedirectResponse
    {
        // Somebody else's guideline answers 404, not 403: its very
        // existence is nobody else's business.
        abort_unless($guideline->user_id === $request->user()->id, 404);

        // Hard delete, unlike the soft retire the chat uses: on this page
        // the user is the author of record and the row list is the archive.
        $guideline->delete();

        return redirect()->route('connect')->with('guideline_deleted', true);
    }
}
