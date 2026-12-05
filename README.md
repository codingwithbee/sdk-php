# Bee PHP SDK

Official PHP client for **Bee**, the local agent backend with a CLI and a REST
API. The SDK is a thin transport client: agent state, storage, providers,
workspaces, chats, context, costs and update logic stay in Bee. The PHP package
only selects a backend, calls it, and normalizes the JSON/NDJSON results into
readonly DTOs.

```php
use CodingWithBee\Bee\Client;

$bee = new Client();          // CLI mode by default
$info = $bee->version();

echo $info->version;          // e.g. 0.5.0
echo $info->agentVersion;     // e.g. 0.2.0
```

- Package: `codingwithbee/bee-sdk`
- Namespace: `CodingWithBee\Bee`
- PHP: 8.2+ (`strict_types=1`, PSR-4)
- Backends: local CLI (`bee-gui`) and REST API (`/v1`)

## Requirements

- PHP 8.2 or newer with `ext-curl` and `ext-json`.
- **CLI mode:** the `bee-gui` executable on `PATH` (or an absolute path passed to
  `useCli()`). It is installed by the Bee CLI release (`bee-gui`).
- **API mode:** a running Bee API, by default `http://127.0.0.1:8787`. The API is
  a local single-user server with **no authentication**; keep it on loopback.

## Installation

```console
$ composer require codingwithbee/bee-sdk
```

## Choosing a backend

A client talks to exactly one backend at a time. Switching resets the
transport and returns the same client for chaining.

```php
$bee = (new Client())->useCli();                 // bee-gui
$bee = (new Client())->useCli('/opt/bee-gui');   // custom executable
$bee = (new Client())->useApi();                 // http://127.0.0.1:8787
$bee = (new Client())->useApi('http://127.0.0.1:9000');

$bee->backend(); // "cli" or "api"
```

Both backends implement the same surface and return the same DTOs. CLI mode
runs the executable without a shell and forwards arguments as an argv array, so
prompts and paths are not shell-escaped twice. API mode targets
`<baseUrl>/v1`; passing a base URL that already ends in `/v1` is accepted.

## Quick start

```php
use CodingWithBee\Bee\Client;
use CodingWithBee\Bee\Dto\MessageOptions;

$bee = (new Client())->useCli();

// Tools and workspaces
$tools = $bee->listTools();
$workspace = $bee->createWorkspace('my-project', ['/home/me/project']);

// Chats
$chat = $bee->createChat($workspace->name, 'Refactor the parser');
$result = $bee->sendMessage($chat->id, 'Summarize the public API', new MessageOptions(
    provider: 'deepseek',
    model: 'deepseek-chat',
));

echo $result->text;
```

Chats are never created implicitly. `createChat()` is the explicit step, and
`sendMessage()`/`streamMessage()` require an existing chat id.

## Surface

| Method | Returns | Notes |
| --- | --- | --- |
| `version()` | `VersionInfo` | Frontend, agent version and active backend |
| `listTools()` | `list<string>` | Tools available to the backend |
| `listWorkspaces()` | `list<Workspace>` | Registered workspaces |
| `createWorkspace(string $name, array $directories)` | `Workspace` | First directory is primary; missing directories are created |
| `deleteWorkspace(string $idOrName)` | `void` | Removes the registration; files are kept |
| `listChats(string $workspace)` | `list<Chat>` | Newest first |
| `createChat(string $workspace, string $title = '')` | `Chat` | Explicit chat creation |
| `getChat(string $chatId)` | `Chat` | Chat identity/transcript envelope |
| `deleteChat(string $chatId)` | `void` | Deletes the chat and transcript |
| `sendMessage(string $chatId, string $prompt, ?MessageOptions $options = null)` | `MessageResult` | Non-streaming turn |
| `streamMessage(string $chatId, string $prompt, callable $onEvent)` | `void` | Invokes `$onEvent` per `bee.stream` v1 event |
| `checkUpdate()` | `UpdateInfo` | Normalized availability for the selected backend |
| `update(?callable $onProgress = null)` | `UpdateResult` | Installs the update through the selected backend |

## DTOs

| DTO | Properties |
| --- | --- |
| `VersionInfo` | `frontend`, `version`, `agentVersion`, `backend` |
| `Workspace` | `id`, `name`, `directories` |
| `Chat` | `id`, `workspaceId`, `title` |
| `MessageOptions` | `provider`, `model`, `yes`, `images` |
| `MessageResult` | `chatId`, `text`, `events` (`list<StreamEvent>`) |
| `StreamEvent` | `type`, `data` (complete `bee.stream` event; `data['type']` too) |
| `UpdateInfo` | `available`, `frontend`, `currentVersion`, `latestVersion`, `currentAgentVersion`, `latestAgentVersion`, `downloadUrl` |
| `UpdateProgress` | `phase` (`downloading`/`installing`), `received`, `total` |
| `UpdateResult` | `updated`, `restartRequired`, `version`, `message` |

CLI mode does not expose a workspace id; `Workspace::$id` falls back to the
workspace name, which is also accepted by `deleteWorkspace()`. `Chat::$workspaceId`
is the id returned by the API and the workspace path/name reported by the CLI.

## Messages and options

```php
use CodingWithBee\Bee\Dto\MessageOptions;

$options = new MessageOptions(
    provider: 'deepseek',
    model: 'deepseek-chat',
    yes: true,                         // approve dangerous tools for this turn
    images: [
        '/home/me/screenshot.png',
        ['data' => 'data:image/png;base64,...', 'name' => 'inline.png'],
    ],
);

$result = $bee->sendMessage($chatId, 'Describe the screenshot', $options);
```

In API mode images are sent as `ImageInput` objects (`path`, `data` or
`base64`). In CLI mode path images are forwarded with `--image`; base64/data
images are written to a temporary file for the duration of the command and
deleted afterwards. `yes` maps to `--yes` in CLI mode and `auto_approve` in API
mode.

### Streaming

```php
use CodingWithBee\Bee\Dto\StreamEvent;

$bee->streamMessage($chatId, 'Write a haiku', function (StreamEvent $event): void {
    if ($event->type === 'message_delta') {
        echo $event->data['text'];
    }

    if ($event->type === 'done') {
        echo PHP_EOL;
    }
});
```

`StreamEvent::$data` is the complete decoded event, so fields such as
`sequence`, `tool`, `usage` and `provider` remain available even when the SDK
does not model them explicitly. Errors in the stream are delivered to the
callback and then raised (`CliException`/`ApiException`); a stream without a
terminal `done` event is rejected.

## Updates

```php
$info = $bee->checkUpdate();

if ($info->available) {
    printf("Bee %s -> %s\n", $info->currentVersion, $info->latestVersion);
}

$result = $bee->update(function (UpdateProgress $progress): void {
    echo $progress->phase, ' ', $progress->percent() ?? 0, "%\n";
});

if ($result->updated) {
    echo 'Installed ', $result->version, PHP_EOL;
}
```

Availability is normalized from the backend payload. If `available` is absent,
the SDK compares the current and latest frontend/agent versions and reports an
update when either differs. The selected backend performs the check/install; the
SDK never downloads or replaces binaries itself.

Expected payloads:

CLI `bee-gui --check-update --json`:

```json
{"type":"update_check","available":true,"frontend":"bee-cli","name":"CLI","current_version":"0.5.0","latest_version":"0.6.0","current_agent_version":"0.2.0","latest_agent_version":"0.2.0","download_url":"https://codewithbee.com/dist/linux/CLI/bee-gui"}
```

CLI `bee-gui --update --json` (also accepts NDJSON progress lines before the
final object):

```json
{"type":"update","updated":true,"restart_required":false,"version":"0.6.0","message":""}
```

API `GET /v1/update` and `POST /v1/update` return the same normalized fields
without the `type` wrapper.

## Errors

There are no silent failures. Every non-2xx API response, network error, CLI
non-zero exit, malformed JSON/NDJSON payload and missing terminal event raises
an exception.

```php
use CodingWithBee\Bee\Exception\ApiException;
use CodingWithBee\Bee\Exception\CliException;

try {
    $bee->getChat('missing');
} catch (ApiException $exception) {
    $exception->status;       // HTTP status (0 for network errors)
    $exception->status();
    $exception->errorCode;    // stable machine-readable code
    $exception->code();
    $exception->getMessage();
    $exception->details;      // optional structured context
    $exception->body();       // raw response body
} catch (CliException $exception) {
    $exception->exitCode;     // process exit code (124 on timeout)
    $exception->exitCode();
    $exception->errorCode;
    $exception->getMessage();
    $exception->command;      // full argv array
    $exception->commandLine();
    $exception->stderr;
    $exception->stdout;
}
```

Both exception types extend `CodingWithBee\Bee\Exception\BeeException`, whose
`status()` mirrors `getCode()` and whose `errorCode()` returns the stable code.
CLI commands run with a 600-second default timeout and are terminated when it
expires.

## Backend mappings

| Operation | CLI | API |
| --- | --- | --- |
| `version` | `bee-gui --version` (text or JSON) | `GET /v1/version` |
| `listTools` | `--list-tools --json` | `GET /v1/tools` |
| `listWorkspaces` | `--list-workspaces --json` | `GET /v1/workspaces` |
| `createWorkspace` | `--create-workspace <dir0> --name <name> --directory <dirN> --json` | `POST /v1/workspaces` `{name, path, directories}` |
| `deleteWorkspace` | `--delete-workspace <idOrName> --json` | `DELETE /v1/workspaces/{id}` |
| `listChats` | `--list-chats --workspace <workspace> --json` | `GET /v1/chats?workspace={workspace}` |
| `createChat` | `--create-chat --workspace <workspace> --name <title> --json` | `POST /v1/chats` `{workspace, title?}` |
| `getChat` | `--show-chat <id> --json` | `GET /v1/chats/{id}` |
| `deleteChat` | `--delete-chat <id> --json` | `DELETE /v1/chats/{id}` |
| `sendMessage` | `--prompt <text> --chat <id> --json` + options | `POST /v1/chats/{id}/messages` |
| `streamMessage` | same with NDJSON `bee.stream` output | `POST /v1/chats/{id}/messages/stream` |
| `checkUpdate` | `--check-update --json` | `GET /v1/update` |
| `update` | `--update --json` | `POST /v1/update` |

`VersionInfo::$frontend` is `bee-cli` in CLI mode and `bee-api` in API mode;
`backend` is `cli` or `api`.

## Development

```console
$ composer install
$ composer test
$ find src tests -name '*.php' -print0 | xargs -0 -n1 php -l
```

The test suite runs entirely locally:

- a fake `bee-gui` script records argv and returns scripted JSON/NDJSON;
- a PHP built-in HTTP server implements the `/v1` fixtures and records requests;
- both backends, DTO parsing, parameters, streaming, errors and updates are
  covered.

Tests live in `tests/` (never under `src/`) and the suite is run with PHPUnit 11.

## License

Apache-2.0. See [LICENSE](LICENSE).
