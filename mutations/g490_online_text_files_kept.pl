# The files in a removed user's online text stay.
my $from = q~        self::delete_own_files('assign_submission', 'assignsubmission_onlinetext', 'submissions_onlinetext');
~;
my $to = q~~;
s/\Q$from\E/$to/s;
