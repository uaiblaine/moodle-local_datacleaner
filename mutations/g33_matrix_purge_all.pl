# With no environment of this site, nothing is purged.
my $from = q~        if ($keepenvid === null) {
            $DB->delete_records('cleaner_environment_matrixd');
            return;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
