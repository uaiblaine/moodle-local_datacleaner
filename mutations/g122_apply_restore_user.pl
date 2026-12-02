# The matrix leaves the administrator as the current user.
my $from = q~        } finally {
            \core\session\manager::set_user($previoususer);
        }~;
my $to = q~        } finally {
        }~;
s/\Q$from\E/$to/s;
