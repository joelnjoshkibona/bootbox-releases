<?php

namespace App\Platform\Support\Sms;

/** the tests' driver: records every message ({to, text, reference}) and fails while told to. */
class FakeSmsGateway implements SmsGateway
{
    /** @var array<int, array{to: string, text: string, reference: ?string}> */
    public array $sent = [];

    public ?string $failWith = null;

    private int $n = 0;

    public function send(string $to, string $text, ?string $reference = null): SmsResult
    {
        if ($this->failWith !== null) {
            return SmsResult::failed($this->failWith);
        }
        $this->sent[] = ['to' => $to, 'text' => $text, 'reference' => $reference];

        return SmsResult::sent('fake-'.(++$this->n));
    }

    /** The texts sent to $to (all when null). @return string[] */
    public function textsTo(?string $to = null): array
    {
        return array_values(array_map(fn ($m) => $m['text'], array_filter($this->sent, fn ($m) => $to === null || $m['to'] === $to)));
    }
}
