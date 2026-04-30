<?php

namespace App\Application\Services;

class DomainAuthenticationService
{
    /**
     * @param  array<string,string>  $dkimTokens
     * @return array<int,array<string,string>>
     */
    public function buildExpectedRecords(string $domain, array $dkimTokens): array
    {
        $domain = mb_strtolower(trim($domain));
        $spfInclude = trim((string) config('sendflow.domain_auth.spf_include', 'amazonses.com'));
        $dmarcPolicy = trim((string) config('sendflow.domain_auth.dmarc_policy', 'none'));
        $dmarcRua = trim((string) config('sendflow.domain_auth.dmarc_rua', ''));
        $ruaValue = $dmarcRua !== '' ? $dmarcRua : 'mailto:dmarc@'.$domain;

        $records = [
            [
                'type' => 'TXT',
                'host' => $domain,
                'value' => 'v=spf1 include:'.$spfInclude.' ~all',
                'purpose' => 'SPF',
            ],
            [
                'type' => 'TXT',
                'host' => '_dmarc.'.$domain,
                'value' => 'v=DMARC1; p='.$dmarcPolicy.'; rua='.$ruaValue.'; fo=1',
                'purpose' => 'DMARC',
            ],
        ];

        foreach ($dkimTokens as $selector => $token) {
            if (! is_string($selector) || ! is_string($token) || $selector === '' || $token === '') {
                continue;
            }

            $records[] = [
                'type' => 'CNAME',
                'host' => $selector.'._domainkey.'.$domain,
                'value' => $token.'.dkim.amazonses.com',
                'purpose' => 'DKIM',
            ];
        }

        return $records;
    }

    /**
     * @param  array<string,string>  $dkimTokens
     * @param  array<int,array<string,string>>|null  $dnsSnapshot
     * @return array{
     *   spf_verified:bool,
     *   dkim_verified:bool,
     *   dmarc_verified:bool,
     *   status:string,
     *   mode:string,
     *   observed_records:array<int,array<string,string>>,
     *   missing_records:array<int,array<string,string>>
     * }
     */
    public function verify(string $domain, array $dkimTokens, ?array $dnsSnapshot = null): array
    {
        $expected = $this->buildExpectedRecords($domain, $dkimTokens);
        $observed = $dnsSnapshot ?? $this->lookupDnsRecords($domain, array_keys($dkimTokens));
        $mode = $dnsSnapshot === null ? 'live_dns' : 'snapshot';

        $spfVerified = $this->hasSpf($domain, $observed);
        $dmarcVerified = $this->hasDmarc($domain, $observed);
        $dkimVerified = $this->hasAllDkim($domain, $dkimTokens, $observed);

        $missing = array_values(array_filter($expected, function (array $record) use ($observed): bool {
            return ! $this->recordExists($record, $observed);
        }));

        return [
            'spf_verified' => $spfVerified,
            'dkim_verified' => $dkimVerified,
            'dmarc_verified' => $dmarcVerified,
            'status' => $spfVerified && $dkimVerified && $dmarcVerified ? 'verified' : 'pending',
            'mode' => $mode,
            'observed_records' => $observed,
            'missing_records' => $missing,
        ];
    }

    /**
     * @param  array<int,array<string,string>>  $observed
     */
    private function hasSpf(string $domain, array $observed): bool
    {
        foreach ($observed as $record) {
            if (($record['type'] ?? '') !== 'TXT') {
                continue;
            }

            if (($record['host'] ?? '') !== $domain) {
                continue;
            }

            $value = mb_strtolower((string) ($record['value'] ?? ''));
            $spfInclude = mb_strtolower((string) config('sendflow.domain_auth.spf_include', 'amazonses.com'));
            if (str_contains($value, 'v=spf1') && str_contains($value, 'include:'.$spfInclude)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int,array<string,string>>  $observed
     */
    private function hasDmarc(string $domain, array $observed): bool
    {
        $expectedHost = '_dmarc.'.$domain;

        foreach ($observed as $record) {
            if (($record['type'] ?? '') !== 'TXT') {
                continue;
            }

            if (($record['host'] ?? '') !== $expectedHost) {
                continue;
            }

            $value = mb_strtolower((string) ($record['value'] ?? ''));
            if (str_starts_with($value, 'v=dmarc1')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string,string>  $dkimTokens
     * @param  array<int,array<string,string>>  $observed
     */
    private function hasAllDkim(string $domain, array $dkimTokens, array $observed): bool
    {
        foreach ($dkimTokens as $selector => $token) {
            $expected = [
                'type' => 'CNAME',
                'host' => $selector.'._domainkey.'.$domain,
                'value' => $token.'.dkim.amazonses.com',
            ];

            if (! $this->recordExists($expected, $observed)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string,string>  $expected
     * @param  array<int,array<string,string>>  $observed
     */
    private function recordExists(array $expected, array $observed): bool
    {
        foreach ($observed as $record) {
            $typeMatch = mb_strtoupper((string) ($record['type'] ?? '')) === mb_strtoupper((string) ($expected['type'] ?? ''));
            $hostMatch = mb_strtolower((string) ($record['host'] ?? '')) === mb_strtolower((string) ($expected['host'] ?? ''));
            $valueMatch = mb_strtolower(trim((string) ($record['value'] ?? ''))) === mb_strtolower(trim((string) ($expected['value'] ?? '')));

            if ($typeMatch && $hostMatch && $valueMatch) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int,string>  $selectors
     * @return array<int,array<string,string>>
     */
    private function lookupDnsRecords(string $domain, array $selectors): array
    {
        if (! function_exists('dns_get_record')) {
            return [];
        }

        $records = [];
        $domain = mb_strtolower(trim($domain));

        try {
            $rootTxt = dns_get_record($domain, DNS_TXT) ?: [];
            foreach ($rootTxt as $entry) {
                $value = (string) ($entry['txt'] ?? $entry['target'] ?? '');
                if ($value === '') {
                    continue;
                }

                $records[] = [
                    'type' => 'TXT',
                    'host' => $domain,
                    'value' => $value,
                ];
            }
        } catch (\Throwable) {
        }

        try {
            $dmarcHost = '_dmarc.'.$domain;
            $dmarcTxt = dns_get_record($dmarcHost, DNS_TXT) ?: [];
            foreach ($dmarcTxt as $entry) {
                $value = (string) ($entry['txt'] ?? $entry['target'] ?? '');
                if ($value === '') {
                    continue;
                }

                $records[] = [
                    'type' => 'TXT',
                    'host' => $dmarcHost,
                    'value' => $value,
                ];
            }
        } catch (\Throwable) {
        }

        foreach ($selectors as $selector) {
            if (! is_string($selector) || $selector === '') {
                continue;
            }

            try {
                $host = $selector.'._domainkey.'.$domain;
                $cnameRecords = dns_get_record($host, DNS_CNAME) ?: [];
                foreach ($cnameRecords as $entry) {
                    $target = (string) ($entry['target'] ?? '');
                    if ($target === '') {
                        continue;
                    }

                    $records[] = [
                        'type' => 'CNAME',
                        'host' => $host,
                        'value' => rtrim($target, '.'),
                    ];
                }
            } catch (\Throwable) {
            }
        }

        return $records;
    }
}
