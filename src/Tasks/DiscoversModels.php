<?php
// src/Tasks/DiscoversModels.php
// Copyright (c) 2026 The Solo Software Group

namespace TSSG\Works\Tasks;

defined('ABSPATH') || exit;

use TSSG\Works\Apps\Apps;
use TSSG\Works\Model\AbstractModel;

/**
 * Filesystem scan for concrete model classes, over core's
 * src/Model/ and every installed app's with its own namespace, so
 * the cleanup tasks keep purging an app's records after its models
 * move out of core. Shared by CleanupSoftDeletedRecords and
 * CleanupDraftRecords.
 */
trait DiscoversModels
{
    /** @return string[] Fully qualified class names. */
    protected static function discoverModels(): array
    {
        $roots = [dirname(__DIR__) . '/Model' => 'TSSG\\Works\\Model\\'];
        foreach (Apps::all() as $app) {
            $roots[$app::dir() . 'src/Model'] = $app::NAMESPACE . 'Model\\';
        }

        $models = [];
        foreach ($roots as $modelsPath => $namespace) {
            if (!is_dir($modelsPath)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($modelsPath)
            );

            foreach ($iterator as $file) {
                if (!$file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $relativePath = str_replace($modelsPath . '/', '', $file->getPathname());
                $className    = $namespace . str_replace(['/', '.php'], ['\\', ''], $relativePath);

                if (str_contains($className, 'Abstract') || str_contains($className, 'File')) {
                    continue;
                }

                if (!class_exists($className)) {
                    continue;
                }

                $ref = new \ReflectionClass($className);
                if (!$ref->isAbstract() && $ref->isSubclassOf(AbstractModel::class)) {
                    $models[] = $className;
                }
            }
        }

        return $models;
    }

    /**
     * Discover models, find candidate IDs via $repoMethod,
     * and hard-delete each. Returns total deleted count.
     *
     * The cleanup never does what Delete Forever would refuse: a
     * record whose deleteRefusal() answers a sentence is passed over
     * and stays where it is (a trashed expense dated on or before the
     * lock date, a vendor a document still names), whether or not its
     * model restates the rule in forceDelete(). Until pass 5 only a
     * model that did was passed over. And one record that cannot go
     * does not end the run: a repository that refuses by throwing (an
     * account that carries lines) is logged and the next record is
     * tried, where it once stopped every model after it, each night.
     * A draft its model keeps on purpose (isKeptDraft()) is passed
     * over the same way.
     */
    protected static function cleanupDiscoveredModels(string $repoMethod, string $cutoff): int
    {
        $total = 0;

        foreach (self::discoverModels() as $modelClass) {
            $repo = $modelClass::repo();
            if (!$repo) {
                continue;
            }

            $ids = $repo->$repoMethod($cutoff);
            if (empty($ids)) {
                continue;
            }

            $deleted = 0;
            foreach ($ids as $id) {
                try {
                    $model = $modelClass::find($id);
                    if ($model && !$model->isKeptDraft() && $model->deleteRefusal() === null && $model->forceDelete()) {
                        $deleted++;
                    }
                } catch (\Throwable $e) {
                    static::log("Left {$modelClass} {$id} in place: " . get_class($e));
                }
            }

            if ($deleted > 0) {
                static::log("Deleted {$deleted} from {$modelClass}");
                $total += $deleted;
            }
        }

        return $total;
    }
}
