<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** ABA prefix classes; neither assignment nor present institution/payment status. */
enum RtnSeries
{
    case Government;
    case Regular;
    /** Existing 21–32 series; new assignment discontinued in 1985. */
    case Thrift;
    case ElectronicTransaction;
    case TravelersCheck;
}
