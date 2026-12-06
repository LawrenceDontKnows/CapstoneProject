-- Performance indexes for GradeView Online
-- Run each statement individually; ignore "Duplicate key name" errors if index already exists.
CREATE INDEX idx_grades_student ON grades(student_id);
CREATE INDEX idx_grades_teacher ON grades(teacher_id);
CREATE INDEX idx_grades_subject ON grades(subject_id);
CREATE INDEX idx_grades_student_teacher ON grades(student_id, teacher_id);
CREATE INDEX idx_subjects_teacher ON subjects(teacher_id);
CREATE INDEX idx_users_role_status ON users(role, status);
CREATE INDEX idx_users_student_id ON users(student_id);
CREATE INDEX idx_notifications_recipient ON notifications(recipient_id, is_read);
EOF