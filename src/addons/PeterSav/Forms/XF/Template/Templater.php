<?php

namespace PeterSav\Forms\XF\Template;

class Templater extends XFCP_Templater
{
  public function addFunctions(array $functions)
  {
    $functions["user_age"] = "fnUserAge";

    return parent::addFunctions($functions);
  }

  public function fnUserAge($templater, &$escape, $user = null)
  {
    if (!$user) {
      $user = \XF::visitor();
    }

    if (!$user || !$user->user_id || !$user->Profile) {
      return "";
    }

    $year = ($user->Profile->dob_year ?? 0);
    $month = ($user->Profile->dob_month ?? 0);
    $day = ($user->Profile->dob_day ?? 0);

    if ($year <= 0) {
      return "";
    }

    try {
      $now = new \DateTimeImmutable("now");

      // If we have a complete DOB calculate precisely, else fall back to year-only
      if ($month >= 1 && $month <= 12 && $day >= 1 && $day <= 31) {
        $dob = new \DateTimeImmutable(sprintf("%04d-%02d-%02d", $year, $month, $day));
        $diff = $dob->diff($now);
        return max(0, ($diff->y ?? 0));
      }

      return max(0, ($now->format("Y") - $year));
    } catch (\Throwable $e) {
      return "";
    }
  }
}
