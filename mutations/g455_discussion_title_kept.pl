# The title a removed user gave to a discussion stays.
my $from = q~        $DB->set_field_select('forum_discussions', 'name', $title, self::gone_sql('forum_discussions'));
~;
my $to = q~~;
s/\Q$from\E/$to/s;
