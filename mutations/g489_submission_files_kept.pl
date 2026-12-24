# The files of a removed user's assignment submission stay.
my $from = q~        self::delete_own_files('assign_submission', 'assignsubmission_file', 'submission_files');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
