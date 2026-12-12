<?php

declare(strict_types=1);

namespace Zeusi\Bulkhead\Strategy;

enum DecisionOutcome
{
    /** The call may run, holding the permit of the decision. */
    case Admitted;

    /** The call must not run. */
    case Rejected;

    /** The strategy could not decide: what it reads failed, or is not available in this runtime. */
    case Abstained;
}
