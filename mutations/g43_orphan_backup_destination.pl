# The backup destination is scanned again.
my $from = q~        $directories = [$CFG->filedir ?? $CFG->dataroot . '/filedir'];~;
my $to = q~        $directories = [$CFG->filedir ?? $CFG->dataroot . '/filedir', get_config('backup')->backup_auto_destination];~;
s/\Q$from\E/$to/s;
