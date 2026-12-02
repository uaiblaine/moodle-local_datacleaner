# A wash runs while another holds the lock.
my $from = q~            if (!$lock) {
                throw new \moodle_exception('error:washrunning', 'local_datacleaner');~;
my $to = q~            if (false) {
                throw new \moodle_exception('error:washrunning', 'local_datacleaner');~;
s/\Q$from\E/$to/s;
