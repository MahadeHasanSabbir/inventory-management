<?php

it('keeps unchecked uploads off the public disk', function () {
    $disk = config('livewire.temporary_file_upload.disk');

    expect($disk)->toBe('local')
        ->and(config("filesystems.disks.{$disk}.root"))->not->toStartWith(config('filesystems.disks.public.root'))
        ->and(config("filesystems.disks.{$disk}.visibility"))->not->toBe('public');
});
