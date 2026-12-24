<?php

namespace App\Modules\Kernel\System\Logs\Traits;

trait SafeDelete
{
    /**
     * @throws \Exception
     */
    public function safeDelete()
    {
        $relations = $this->getRelations();
        $hasRelated = false;

        foreach ($relations as $relation) {
            if ($this->$relation()->count() > 0) {
                $hasRelated = true;
                break;
            }
        }

        if ($hasRelated) {
            throw new \Exception(
                'Cannot delete record. Related data exists in '.
                implode(', ', $relations)
            );
        }

        return $this->delete();
    }
}
