# The pool is always dataroot/filedir.
my $from = q~        $directories = [$CFG->filedir ?? $CFG->dataroot . '/filedir'];~;
my $to = q~        $directories = [$CFG->dataroot . '/filedir'];~;
s/\Q$from\E/$to/s;
