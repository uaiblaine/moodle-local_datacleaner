# The Environment bar is called when it is not installed.
my $from = q~        if (!$this->is_installed()) {
            return null;
        }~;
my $to = q~~;
s/\Q$from\E/$to/s;
