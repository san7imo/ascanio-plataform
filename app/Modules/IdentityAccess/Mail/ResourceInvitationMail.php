<?php

namespace App\Modules\IdentityAccess\Mail;

use Illuminate\Mail\Mailable;

class ResourceInvitationMail extends Mailable
{
    public function __construct(private string $workspaceName, #[\SensitiveParameter] private string $claimUrl, private string $expiresAt, private bool $work = false, private bool $catalog = false) {}

    public function build(): self
    {
        return $this->subject($this->catalog ? 'Un recurso de catálogo compartido contigo en Ascanio' : ($this->work ? 'Una obra compartida contigo en Ascanio' : 'Un documento compartido contigo en Ascanio'))->view('mail.resource-invitation', [
            'isWork' => $this->work || $this->catalog, 'isCatalog' => $this->catalog, 'workspaceName' => $this->workspaceName, 'claimUrl' => $this->claimUrl, 'expiresAt' => $this->expiresAt,
        ]);
    }
}
