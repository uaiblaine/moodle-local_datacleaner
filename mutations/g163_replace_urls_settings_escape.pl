# The Environment bar's production URL reaches the heading raw.
my $from = q~$prodwwwroot = \local_datacleaner\lib::markdown_safe(
        \local_datacleaner\lib::redact_url(\local_datacleaner\lib::get_envbar_prod_wwwroot() ?? '')
    );~;
my $to = q~$prodwwwroot = \local_datacleaner\lib::get_envbar_prod_wwwroot();~;
s/\Q$from\E/$to/s;
