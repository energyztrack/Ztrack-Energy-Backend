<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * A list of exception types with their corresponding custom log levels.
     *
     * @var array<class-string<\Throwable>, \Psr\Log\LogLevel::*>
     */
    protected $levels = [
        //
    ];

    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     *
     * @return void
     */
    public function register()
    {
        $this->reportable(function (Throwable $e) {
            //
        });
    }

    /**
     * Attach the correlation ID to every reported exception (JSON log + alert webhook).
     */
    protected function context()
    {
        return array_filter(array_merge(parent::context(), [
            'request_id' => request()?->attributes->get('request_id'),
        ]));
    }

    public function render($request, Throwable $e)
    {
        if ($e instanceof HttpResponseException) {
            return $e->getResponse();
        }

        if ($e instanceof TokenMismatchException || ($e instanceof HttpExceptionInterface && $e->getStatusCode() === 419)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status' => false,
                    'success' => false,
                    'message' => 'Your session has expired. Please sign in again.',
                    'data' => null,
                ], 419);
            }

            if ($request->is('logout')) {
                return redirect()->route('login');
            }

            return redirect()->route('login')
                ->withErrors(['email' => 'Your session expired. Please sign in again.'])
                ->withInput($request->only('email'));
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            if ($e instanceof ValidationException) {
                $firstError = collect($e->errors())->flatten()->first();
                $cleanMsg = is_string($firstError) && trim($firstError) !== ''
                    ? trim($firstError)
                    : (preg_replace('/\s*\(and \d+ more errors?\)\.?$/i', '', $e->getMessage()) ?: 'Please check your input and try again.');

                return response()->json([
                    'status' => false,
                    'success' => false,
                    'message' => $cleanMsg,
                    'data' => null,
                    'errors' => $e->errors(),
                ], $e->status);
            }

            if ($e instanceof AuthenticationException) {
                return response()->json([
                    'status' => false,
                    'success' => false,
                    'message' => 'Your session has expired. Please sign in again.',
                    'data' => null,
                ], 401);
            }

            if ($e instanceof AuthorizationException) {
                return response()->json([
                    'status' => false,
                    'success' => false,
                    'message' => $this->sanitizePublicMessage($e->getMessage(), 403),
                    'data' => null,
                ], 403);
            }

            if ($e instanceof ModelNotFoundException) {
                return response()->json([
                    'status' => false,
                    'success' => false,
                    'message' => 'The requested record could not be found.',
                    'data' => null,
                ], 404);
            }

            if ($e instanceof ThrottleRequestsException) {
                return response()->json([
                    'status' => false,
                    'success' => false,
                    'message' => 'Too many requests. Please wait a moment and try again.',
                    'data' => null,
                ], 429, $e->getHeaders());
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();

                return response()->json([
                    'status' => false,
                    'success' => false,
                    'message' => $this->sanitizePublicMessage($e->getMessage(), $status),
                    'data' => null,
                ], $status, $e->getHeaders());
            }

            return response()->json([
                'status' => false,
                'success' => false,
                'message' => 'Something went wrong on our end. Please try again in a moment.',
                'data' => null,
                'request_id' => $request->attributes->get('request_id'),
            ], 500);
        }

        return parent::render($request, $e);
    }

    private function sanitizePublicMessage(?string $message, int $status): string
    {
        if ($status >= 500) {
            return 'Something went wrong on our end. Please try again in a moment.';
        }

        $trimmed = trim((string) $message);
        $hasTechnicalJargon = $trimmed === ''
            || preg_match('/\b(SQLSTATE|PDOException|QueryException|Stack trace|HttpException|Too Many Attempts)\b/i', $trimmed) === 1
            || str_contains($trimmed, 'This action is unauthorized')
            || str_contains($trimmed, 'The route ')
            || str_contains($trimmed, 'No query results');

        if ($hasTechnicalJargon) {
            return match ($status) {
                401, 419 => 'Your session has expired. Please sign in again.',
                403 => 'You do not have permission to perform this action.',
                404 => 'The requested record could not be found.',
                422 => 'Please check the entered details and try again.',
                429 => 'Too many requests. Please wait a moment and try again.',
                default => 'Unable to process your request. Please try again.',
            };
        }

        return $trimmed;
    }
}
