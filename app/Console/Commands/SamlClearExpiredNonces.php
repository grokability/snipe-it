<?php

namespace App\Console\Commands;

use App\Services\Saml\SamlNonceStore;
use Illuminate\Console\Command;

class SamlClearExpiredNonces extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'saml:clear_expired_nonces';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clears out expired SAML assertions from the saml_nonces table';

    public function __construct(protected SamlNonceStore $nonceStore)
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $this->nonceStore->clearExpired();

        return 0;
    }
}
