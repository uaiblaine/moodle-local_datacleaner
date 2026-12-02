# A row group is named after the setting alone.
my $from = q~        return 'group_' . sha1(json_encode([$plugin, $configname]));~;
my $to = q~        return 'group_' . $configname;~;
s/\Q$from\E/$to/s;
