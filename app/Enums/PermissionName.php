<?php

namespace App\Enums;

enum PermissionName: string
{
    case PLATFORM_MANAGE = 'platform.manage';
    case INSTITUTIONS_MANAGE = 'institutions.manage';
    case PRODUCTS_MANAGE = 'products.manage';
    case SCENARIOS_MANAGE = 'scenarios.manage';
    case COURSES_CREATE = 'courses.create';
    case COURSES_MANAGE = 'courses.manage';
    case COURSES_DEPLOY_TO_FACULTY = 'courses.deploy_to_faculty';
    case AUDIT_VIEW = 'audit.view';
    case FACULTY_COURSES_VIEW = 'faculty_courses.view';
    case FACULTY_COURSES_VIEW_FIRMS = 'faculty_courses.view_firms';
    case FACULTY_COURSES_MANAGE_STUDENTS = 'faculty_courses.manage_students';
    case FACULTY_COURSES_MANAGE_FIRMS = 'faculty_courses.manage_firms';
    case FACULTY_COURSES_DEPLOY_TO_STUDENTS = 'faculty_courses.deploy_to_students';
    case FACULTY_COURSES_MIMIC_FIRM = 'faculty_courses.mimic_firm';
    case FACULTY_COURSES_CLOSE_QUARTER = 'faculty_courses.close_quarter';
    case FACULTY_COURSES_RELEASE_QUARTER = 'faculty_courses.release_quarter';
    case STUDENT_COURSE_VIEW = 'student_course.view';
    case STUDENT_DECISIONS_EDIT = 'student_decisions.edit';
    case STUDENT_STATEMENTS_VIEW = 'student_statements.view';
    case CERTIFICATIONS_SIGN = 'certifications.sign';
    case CERTIFICATIONS_OVERRIDE = 'certifications.override';
    case ADMIN_OVERRIDE_CERTIFICATION = 'admin.override_certification';

    /**
     * @return array<int, self>
     */
    public static function platformAdmin(): array
    {
        return [
            self::PLATFORM_MANAGE,
            self::INSTITUTIONS_MANAGE,
            self::PRODUCTS_MANAGE,
            self::SCENARIOS_MANAGE,
            self::COURSES_CREATE,
            self::COURSES_MANAGE,
            self::COURSES_DEPLOY_TO_FACULTY,
            self::AUDIT_VIEW,
        ];
    }

    /**
     * @return array<int, self>
     */
    public static function faculty(): array
    {
        return [
            self::FACULTY_COURSES_VIEW,
            self::FACULTY_COURSES_VIEW_FIRMS,
            self::FACULTY_COURSES_MANAGE_STUDENTS,
            self::FACULTY_COURSES_MANAGE_FIRMS,
            self::FACULTY_COURSES_DEPLOY_TO_STUDENTS,
            self::FACULTY_COURSES_MIMIC_FIRM,
            self::FACULTY_COURSES_CLOSE_QUARTER,
            self::FACULTY_COURSES_RELEASE_QUARTER,
        ];
    }

    /**
     * @return array<int, self>
     */
    public static function student(): array
    {
        return [
            self::STUDENT_COURSE_VIEW,
            self::STUDENT_DECISIONS_EDIT,
            self::STUDENT_STATEMENTS_VIEW,
        ];
    }
}
