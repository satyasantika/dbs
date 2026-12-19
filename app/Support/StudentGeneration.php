<?php

namespace App\Support;

class StudentGeneration
{
    /**
     * Angkatan dari username/NIM; aturannya sama dengan
     * ExamRegistrationExaminerSync::resolveYearGeneration.
     */
    public static function fromUsername(?string $username): int
    {
        $username = (string) $username;

        if (preg_match('/^(20\d{2})/', $username, $matches)) {
            return (int) $matches[1];
        }

        if (preg_match('/^(\d{2})/', $username, $matches)) {
            return (int) ('20'.$matches[1]);
        }

        return (int) date('Y');
    }
}
