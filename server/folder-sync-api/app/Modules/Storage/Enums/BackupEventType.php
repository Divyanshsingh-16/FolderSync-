<?php

namespace App\Modules\Storage\Enums;

enum BackupEventType: string
{
    case JobCreated = 'job.created';
    case ChunkReceived = 'chunk.received';
    case ChunkDeduplicated = 'chunk.deduplicated';
    case ChunkRejected = 'chunk.rejected';
    case ManifestUpdated = 'manifest.updated';
    case SnapshotCommitted = 'snapshot.committed';
    case SnapshotExpired = 'snapshot.expired';
    case ScheduleTriggered = 'schedule.triggered';
    case SnapshotRestore = 'snapshot.restored';
    case RestoreRequested = 'restore.requested';
    case ReplicaAvailable = 'replica.available';
    case ReplicaFailed = 'replica.failed';
    case ChunkCollected = 'chunk.collected';
}
