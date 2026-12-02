# A dry run enables the post-wash task.
my $from = q~        if (!$dryrun && !empty($options['run-post-wash'])~;
my $to = q~        if (!empty($options['run-post-wash'])~;
s/\Q$from\E/$to/s;
