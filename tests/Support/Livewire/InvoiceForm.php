<?php

declare(strict_types=1);

namespace Gabrieldav1108\ServerAnalytics\Tests\Support\Livewire;

use Gabrieldav1108\ServerAnalytics\Attributes\NotRecorded;
use Gabrieldav1108\ServerAnalytics\Tests\Support\Invoice;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Attributes\On;
use Livewire\Component;
use RuntimeException;

final class InvoiceForm extends Component
{
    public string $document = '';

    public int $saves = 0;

    public function save(): string
    {
        $this->saves++;

        return 'saved';
    }

    public function saveDocument(string $document, string $email): void
    {
        $this->document = $document.$email;
    }

    public function validateDocument(): void
    {
        $this->validate(['document' => 'required']);
    }

    public function forbidden(): void
    {
        abort(403);
    }

    public function unauthorized(): void
    {
        throw new AuthorizationException;
    }

    public function missing(): void
    {
        throw (new ModelNotFoundException)->setModel(Invoice::class);
    }

    public function crash(): void
    {
        throw new RuntimeException('database is down');
    }

    #[NotRecorded]
    public function heartbeat(): void {}

    #[On('invoice-saved')]
    public function refreshTotals(): void {}

    public function _startUpload(): void {}

    public function render(): string
    {
        return '<div></div>';
    }
}
