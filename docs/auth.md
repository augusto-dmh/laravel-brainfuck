# Authentication

Authentication is four layers: a session, a CSRF token, a guard that resolves a
user, and gates or policies that answer "may this user do it?". The demo wires
all four through Brainfuck-rendered forms.

## Sessions and CSRF

`StartSession` starts a file-backed session, attaches it to the request,
persists it after the response and queues the session cookie. `VerifyCsrfToken`
rejects unsafe requests without a token and accepts `_token` or
`X-CSRF-TOKEN`.

```php
use Laravel\Brainfuck\Http\Middleware\StartSession;
use Laravel\Brainfuck\Http\Middleware\VerifyCsrfToken;

$router->middleware([StartSession::class, VerifyCsrfToken::class]);
```

A form renders the token with the session and posts it back:

```php
$token = $request->session()->token();
// <input type="hidden" name="_token" value="{{ token }}">
```

Sessions also carry flash data, old input and validation errors. Flash data
survives exactly one redirect; `ageFlashData()` runs when the next request
starts the session.

## Validation

`$request->validate()` returns only the validated fields or throws
`ValidationException`. HTML requests are redirected back with flashed errors;
JSON requests receive a 422 body.

```php
$data = $request->validate([
    'title' => 'required|string|min:3|max:120',
    'email' => 'required|email|unique:users,email',
    'body' => 'nullable|string',
    'image' => 'nullable|file|image|mimes:jpg,jpeg,png,webp|max:2048',
]);
```

Rules include `required`, `string`, `integer`, `numeric`, `boolean`,
`accepted`, `email`, `url`, `ip`, `date`, `array`, `json`, `alpha`,
`alpha_dash`, `alpha_num`, `uuid`, `min`, `max`, `size`, `between`,
`confirmed`, `same`, `different`, `in`, `not_in`, `regex`, `unique`, `exists`,
`file`, `image` and `mimes`. For uploads, `min`/`max` are kilobytes.

## Hashing and the guard

`Hash::make()` and `Hash::check()` use bcrypt or argon2id according to
`config/hashing.php`. The session guard stores the user id in the session,
rotates the id on login and logout, and keeps remember-me tokens hashed in the
database.

```php
use Laravel\Brainfuck\Support\Facades\Auth;

if (Auth::attempt(['email' => $email, 'password' => $password], remember: true)) {
    return Response::redirect('/dashboard');
}

Auth::login($user);
Auth::logout();
Auth::user();
Auth::check();
```

The `Authenticate` middleware redirects guests to `/login` and remembers the
intended URL; JSON requests receive a 401. `RedirectIfAuthenticated` keeps
signed-in users away from the login and registration pages.

## Gates and policies

A gate is a closure ability. A policy is a class named after the model, in
`App\Policies`, discovered automatically.

```php
use Laravel\Brainfuck\Support\Facades\Gate;

Gate::define('manage-tape', fn (User $user): bool => $user->email === 'admin@example.com');
Gate::authorize('manage-tape');
```

The demo owns comments through `CommentPolicy`:

```php
final class CommentPolicy
{
    public function delete(Authenticatable $user, Comment $comment): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        $owner = $comment->getAttribute('user_id');

        return is_numeric($owner) && (int) $owner === (int) $user->getKey();
    }
}
```

`DELETE /comments/{id}` calls `Gate::authorize('delete', $comment)`. A denied
ability becomes a 403 page (or a 403 JSON body) through
`AuthorizationException`. The post page only renders a delete form when
`Gate::allows('delete', $comment)` is true, so the UI and the policy agree.

Policies may also define `before()`, and a gate can be scoped to a user with
`Gate::forUser($user)`. `any()` and `none()` answer several abilities at once.

## Password reset and email verification

Both are built on the mail layer and store SHA-256 token hashes with an
expiry:

```php
use Laravel\Brainfuck\Support\Facades\EmailVerification;
use Laravel\Brainfuck\Support\Facades\Password;

$status = Password::sendResetLink(['email' => $email]);
Password::reset($input, fn (User $user, string $password) => /* ... */);

EmailVerification::send($user);
EmailVerification::verify($email, $token);
```

The demo writes mail to `storage/logs/mail.log` when `MAIL_MAILER=log`, so the
reset and verification links are visible without an SMTP server. Social login
uses the same guard: GitHub and Google drivers complete the authorization-code
flow in `Auth\Social` and sign the resolved user in.

## The demo flow

| Route | Protection |
|---|---|
| `GET /login`, `POST /login` | CSRF, guest only |
| `GET /register`, `POST /register` | CSRF, guest only |
| `GET /dashboard` | `Authenticate` |
| `POST /blog/{id}/comments` | `Authenticate` + CSRF + validation |
| `DELETE /comments/{id}` | `Authenticate` + CSRF + `CommentPolicy` |
| `POST /blog/{id}/image` | `Authenticate` + CSRF + author check |

Next: [queues](queues.md).
