# The environment's name reaches the setting's title unescaped.
my $from = q~new lang_string('sqlenvironment', 'cleaner_custom_sql_post', s($env->showtext))~;
my $to = q~new lang_string('sqlenvironment', 'cleaner_custom_sql_post', $env->showtext)~;
s/\Q$from\E/$to/s;
