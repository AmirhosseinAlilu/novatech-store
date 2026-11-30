<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Actions\Payments\HandleGatewayCallbackAction;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class GatewayCallbackController extends Controller
{
    public function __invoke(Request $request, string $gateway, HandleGatewayCallbackAction $handle): RedirectResponse
    {
        $reference = (string) $request->query('ref', '');
        $payload = $request->all();

        $url = $handle->execute($reference, $payload);

        return redirect()->away($url);
    }
}
