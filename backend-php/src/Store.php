<?php
declare(strict_types=1);

namespace Coco;

use PDO;

final class Store
{
    public static function getTodayIso(): string
    {
        return date('Y-m-d');
    }

    public static function getCurrentMonth(): string
    {
        return date('Y-m');
    }

    public static function getCurrentSchoolYear(): string
    {
        $y = (int) date('Y');
        $m = (int) date('n');
        return $m >= 9 ? "{$y}-" . ($y + 1) : ($y - 1) . "-{$y}";
    }

    public static function findUserByEmail(string $email): ?array
    {
        $stmt = Database::get()->prepare('SELECT * FROM coco_users WHERE LOWER(email) = LOWER(?) LIMIT 1');
        $stmt->execute([trim($email)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getSchool(): array
    {
        $row = Database::get()->query('SELECT * FROM coco_school_meta WHERE id = 1')->fetch();
        $school = $row ?: [
            'id' => 1,
            'name' => 'COCO',
            'director' => 'Vinia',
            'school_year' => self::getCurrentSchoolYear(),
            'currency' => 'XOF',
        ];
        $school['schoolYear'] = $school['school_year'] ?? self::getCurrentSchoolYear();
        return $school;
    }

    public static function getSnapshot(): array
    {
        $pdo = Database::get();
        return [
            'school'           => self::getSchool(),
            'classes'          => $pdo->query('SELECT * FROM coco_classes WHERE COALESCE(archived, 0) = 0 ORDER BY name ASC')->fetchAll(),
            'teachers'         => $pdo->query('SELECT * FROM coco_teachers ORDER BY full_name ASC')->fetchAll(),
            'parents'          => $pdo->query('SELECT * FROM coco_parents ORDER BY full_name ASC')->fetchAll(),
            'students'         => $pdo->query('SELECT * FROM coco_students WHERE COALESCE(archived, 0) = 0 ORDER BY last_name ASC, first_name ASC')->fetchAll(),
            'invoices'         => $pdo->query('SELECT i.* FROM coco_invoices i INNER JOIN coco_students s ON s.id = i.student_id WHERE COALESCE(s.archived, 0) = 0 ORDER BY i.created_at DESC')->fetchAll(),
            'payment_elements' => $pdo->query('SELECT * FROM coco_payment_elements ORDER BY sort_order ASC, label ASC')->fetchAll(),
            'events'           => $pdo->query('SELECT * FROM coco_events ORDER BY date ASC')->fetchAll(),
        ];
    }

    public static function mapStudent(array $r): array
    {
        return [
            'id'                    => $r['id'],
            'matricule'             => $r['matricule'],
            'firstName'             => $r['first_name'],
            'lastName'              => $r['last_name'],
            'gender'                => $r['gender'],
            'birthDate'             => $r['birth_date'],
            'birthPlace'            => $r['birth_place'],
            'classId'               => $r['class_id'],
            'parentId'              => $r['parent_id'],
            'schoolYear'            => $r['school_year'],
            'enrollmentType'        => $r['enrollment_type'],
            'canteen'               => (bool) $r['canteen'],
            'address'               => $r['address'],
            'doctorInfo'            => $r['doctor_info'],
            'bloodGroup'            => $r['blood_group'],
            'dietaryRegime'         => $r['dietary_regime'],
            'presentToday'          => (bool) $r['present_today'],
            'monthlyAttendanceRate' => (int) $r['monthly_attendance_rate'],
            'documents'             => json_decode((string) ($r['documents'] ?? '[]'), true) ?: [],
            'createdAt'             => $r['created_at'],
        ];
    }

    public static function mapClass(array $r): array
    {
        return [
            'id'             => $r['id'],
            'name'           => $r['name'],
            'level'          => $r['level'],
            'room'           => $r['room'] ?? '',
            'leadTeacher'    => $r['lead_teacher'],
            'monthlyTuition' => (int) $r['monthly_tuition'],
            'canteenFee'     => (int) $r['canteen_fee'],
        ];
    }

    public static function mapParent(array $r): array
    {
        return [
            'id'            => $r['id'],
            'fullName'      => $r['full_name'],
            'relationship'  => $r['relationship'],
            'phone'         => $r['phone'],
            'email'         => $r['email'],
            'address'       => $r['address'],
            'accountStatus' => $r['account_status'],
            'lastInvitedAt' => $r['last_invited_at'],
            'children'      => [],
        ];
    }

    public static function mapInvoice(array $r): array
    {
        return [
            'id'            => $r['id'],
            'number'        => $r['number'],
            'studentId'     => $r['student_id'],
            'parentId'      => $r['parent_id'],
            'classId'       => $r['class_id'],
            'month'         => $r['month'],
            'dueDate'       => $r['due_date'],
            'items'         => json_decode((string) ($r['items'] ?? '[]'), true) ?: [],
            'total'         => (int) $r['total'],
            'status'        => $r['status'],
            'paymentMethod' => $r['payment_method'],
            'paidAt'        => $r['paid_at'],
            'createdAt'     => $r['created_at'],
        ];
    }

    public static function mapPaymentElement(array $r): array
    {
        return [
            'id'        => $r['id'],
            'label'     => $r['label'],
            'price'     => (int) $r['price'],
            'amount'    => (int) $r['price'],
            'sortOrder' => (int) $r['sort_order'],
        ];
    }

    public static function mapTeacher(array $r): array
    {
        return [
            'id'        => $r['id'],
            'civility'  => $r['civility'],
            'firstName' => $r['first_name'],
            'lastName'  => $r['last_name'],
            'fullName'  => $r['full_name'],
            'phone'      => $r['phone'],
            'email'      => $r['email'],
            'address'    => $r['address'],
            'nationalId' => $r['national_id'] ?? '',
            'photo'           => $r['photo'],
            'status'          => $r['status'],
            'assignedClasses' => [],
            'leadClassId'     => null,
        ];
    }
}
