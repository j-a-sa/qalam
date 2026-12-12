<?php

declare(strict_types=1);

namespace App\Console\Commands\Qalam;

use App\Core\Security\FileIntegrity;

class IntegrityCommand extends QalamCommand
{
    protected $signature = 'qalam:integrity';

    protected $description = 'Compare core files with the release checksums and list changed, missing and unknown files';

    protected function perform(): int
    {
        $result = FileIntegrity::check();

        if ($result['status'] === 'no_manifest' && $result['counts']['suspicious'] === 0) {
            return $this->failure($this->t('doctor.integrity.no_manifest'), $result);
        }

        if (! $this->json()) {
            foreach (['changed', 'missing', 'unknown', 'suspicious'] as $kind) {
                if ($result[$kind] !== []) {
                    $this->components->twoColumnDetail('<fg=yellow>'.$this->t('integrity.'.$kind, ['count' => $result['counts'][$kind]]).'</>');

                    foreach ($result[$kind] as $path) {
                        $this->line('  '.$path);
                    }
                }
            }

            if ($result['signature'] !== 'unsigned') {
                $this->components->twoColumnDetail($this->t('integrity.signature'), $this->t('integrity.signature_'.$result['signature']));
            }
        }

        if ($result['signature'] === 'invalid') {
            return $this->failure($this->t('doctor.integrity.bad_signature'), $result);
        }

        if (FileIntegrity::problems($result) > 0) {
            return $this->failure($this->t('integrity.problems', ['count' => FileIntegrity::problems($result)]), $result);
        }

        return $this->success($this->t('doctor.integrity.ok', ['version' => (string) $result['version']]), $result);
    }
}
