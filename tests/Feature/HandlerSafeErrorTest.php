<?php

namespace Tests\Feature;

use App\Exceptions\Handler;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use PDOException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class HandlerSafeErrorTest extends TestCase
{
    public function test_database_and_unexpected_exceptions_return_safe_json_messages_and_are_logged(): void
    {
        $message = 'Une erreur est survenue, la valeur saisie n’a pas pu être enregistrée. Vérifiez les champs et réessayez.';
        $exceptions = [
            new QueryException('sqlite', 'select * from confidential_table', [], new PDOException('database detail')),
            new RuntimeException('unexpected secret detail'),
            new HttpException(500, 'unexpected http secret detail'),
        ];

        foreach ($exceptions as $exception) {
            Log::spy();
            $request = Request::create('/form', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
            $handler = app(Handler::class);
            $handler->report($exception);
            $response = $handler->render($request, $exception);

            $this->assertSame(500, $response->getStatusCode());
            $this->assertSame(['message' => $message], json_decode($response->getContent(), true));
            $this->assertStringNotContainsString('confidential_table', $response->getContent());
            $this->assertStringNotContainsString('secret detail', $response->getContent());
        }

        Log::shouldHaveReceived('error')->times(3);
    }

    public function test_form_exception_redirects_with_input_and_a_safe_validation_notification(): void
    {
        $message = 'Une erreur est survenue, la valeur saisie n’a pas pu être enregistrée. Vérifiez les champs et réessayez.';

        Route::middleware('web')->post('/_test-safe-error', function () {
            throw new RuntimeException('unexpected secret detail');
        });

        $this->from('/admin/cours')
            ->post('/_test-safe-error', ['_mode' => 'ajout', 'prix_particulier' => '999999999999999'])
            ->assertRedirect(url('/admin/cours'))
            ->assertSessionHas('_old_input._mode', 'ajout')
            ->assertSessionHas('_old_input.prix_particulier', '999999999999999')
            ->assertSessionHasErrors(['erreur' => $message]);
    }
}
