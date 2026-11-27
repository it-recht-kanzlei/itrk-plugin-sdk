<?php

namespace ITRechtKanzlei\LegalText\Sdk\Tests;

use ITRechtKanzlei\LegalText\Sdk\LTIAccountListResult;
use ITRechtKanzlei\LegalText\Sdk\LTIHandler;
use ITRechtKanzlei\LegalText\Sdk\LTIPushData;
use ITRechtKanzlei\LegalText\Sdk\LTIPushResult;

class TestHandler extends LTIHandler {
    public const TOKEN = 'valid-token';

    /** @var LTIPushData|null The data of the last push. */
    public $pushData = null;

    /** @var \Throwable|null Thrown in handleActionPush() if set. */
    public $pushException = null;

    /** @var \Throwable|null Thrown in preHandleRequest() if set. */
    public $preHandleException = null;

    /** @var LTIAccountListResult|null Returned by handleActionGetAccountList() if set. */
    public $accountList = null;

    public function preHandleRequest(): void {
        if ($this->preHandleException !== null) {
            throw $this->preHandleException;
        }
    }

    public function isTokenValid(string $token): bool {
        return hash_equals(self::TOKEN, $token);
    }

    public function handleActionPush(LTIPushData $data): LTIPushResult {
        $this->pushData = $data;
        if ($this->pushException !== null) {
            throw $this->pushException;
        }
        return new LTIPushResult();
    }

    public function handleActionGetAccountList(): LTIAccountListResult {
        if ($this->accountList !== null) {
            return $this->accountList;
        }
        return parent::handleActionGetAccountList();
    }
}
