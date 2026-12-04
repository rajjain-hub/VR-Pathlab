import bcrypt from 'bcryptjs';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const dbFilePath = path.join(__dirname, 'db.json');
const uploadsDir = path.join(__dirname, 'uploads');

let nextUserId = 3;
let nextPackageId = 9;
let nextLabTestId = 21;
let nextBundleId = 9;
let nextBookingId = 3;
let nextEnquiryId = 2;
let nextReportId = 2;
let nextAuditId = 2;
let nextOtpId = 1;

function nowIso() {
  return new Date().toISOString().slice(0, 19).replace('T', ' ');
}

function futureDateStr(daysAhead) {
  const d = new Date(Date.now() + daysAhead * 86400000);
  if (d.getDay() === 0) d.setDate(d.getDate() + 1);
  return d.toISOString().slice(0, 10);
}

// Minimal valid PDF generator for seeded demo reports
function createMinimalPdfBuffer(title, ref) {
  const text = `VR Pathlabs Laboratory Report - ${title} (${ref})`;
  const stream = `BT /F1 14 Tf 50 750 Td (${text.replace(/[()\\]/g, '')}) Tj ET`;
  const objects = [
    '1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj\n',
    '2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj\n',
    '3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >> endobj\n',
    `4 0 obj << /Length ${Buffer.byteLength(stream)} >> stream\n${stream}\nendstream endobj\n`,
    '5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj\n'
  ];
  let body = '%PDF-1.4\n';
  const offsets = [0];
  for (const obj of objects) {
    offsets.push(Buffer.byteLength(body));
    body += obj;
  }
  const xrefOffset = Buffer.byteLength(body);
  body += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
  for (let i = 1; i <= objects.length; i++) {
    body += `${String(offsets[i]).padStart(10, '0')} 00000 n \n`;
  }
  body += `trailer << /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefOffset}\n%%EOF\n`;
  return Buffer.from(body, 'utf8');
}

const seedPdfBuffer = createMinimalPdfBuffer('Basic Health Checkup', 'VR1000000000000001');

export const store = {
  users: [
    {
      id: 1,
      firebase_uid: null,
      full_name: 'Aarav Sharma',
      email: 'patient@vrpathlabs.com',
      phone: '9876543210',
      password_hash: bcrypt.hashSync('Patient@123', 10),
      role: 'customer',
      is_active: 1,
      created_at: nowIso(),
    },
    {
      id: 2,
      firebase_uid: null,
      full_name: 'VR Admin',
      email: 'admin@vrpathlabs.com',
      phone: '9479723120',
      password_hash: bcrypt.hashSync('Admin@123456', 10),
      role: 'admin',
      is_active: 1,
      created_at: nowIso(),
    },
  ],

  healthPackages: [
    {
      id: 1,
      name: 'Basic Health Checkup',
      slug: 'basic',
      detail: 'Includes 10 Tests',
      description: 'Essential preventive screening covering blood count, sugar, kidney, and urine parameters.',
      price: 999,
      image_path: 'img/basic.png',
      included_tests: 'Complete Blood Count (CBC)\nBlood Sugar - Fasting\nUrine Routine Examination\nSerum Creatinine\nBlood Urea\nTotal Cholesterol\nSGOT\nSGPT\nESR\nHemoglobin (Hb)',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '8–10 hours overnight fasting required.',
      home_collection: 'Available across Indore (₹50 home visit charge).',
      report_availability: 'Reports available within 24 hours.',
      is_active: 1,
    },
    {
      id: 2,
      name: 'Advanced Health Checkup',
      slug: 'advanced',
      detail: 'Includes 15 Tests',
      description: 'Expanded health panel including thyroid and lipid screening.',
      price: 1499,
      image_path: 'img/advanced.png',
      included_tests: 'Complete Blood Count (CBC)\nBlood Sugar - Fasting\nHbA1c\nLipid Profile\nThyroid Profile (T3, T4, TSH)\nLiver Function Test (LFT)\nKidney Function Test (KFT)\nUrine Routine Examination',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '10–12 hours fasting recommended.',
      home_collection: 'Available across Indore.',
      report_availability: 'Reports available within 24 hours.',
      is_active: 1,
    },
    {
      id: 3,
      name: 'Comprehensive Health Checkup',
      slug: 'comprehensive',
      detail: 'Includes 21 Tests',
      description: 'Thorough diagnostic evaluation for vital organs, metabolic health, and vitamins.',
      price: 2499,
      image_path: 'img/comp.png',
      included_tests: 'Complete Blood Count (CBC)\nBlood Sugar - Fasting & PP\nHbA1c\nLipid Profile\nLiver Function Test (LFT)\nKidney Function Test (KFT)\nThyroid Profile (T3, T4, TSH)\nSerum Calcium\nSerum Iron\nUric Acid\nUrine Routine Examination',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '10–12 hours overnight fasting required.',
      home_collection: 'Available across Indore.',
      report_availability: 'Reports available within 24–36 hours.',
      is_active: 1,
    },
    {
      id: 4,
      name: 'Premium Health Checkup',
      slug: 'premium',
      detail: 'Complete Full Body Checkup',
      description: 'Complete full body checkup including Vitamin D, Vitamin B12, and inflammation markers.',
      price: 3999,
      image_path: 'img/premium.png',
      included_tests: 'Complete Blood Count (CBC)\nHbA1c & Fasting Blood Sugar\nLipid Profile\nLiver Function Test (LFT)\nKidney Function Test (KFT)\nThyroid Profile (T3, T4, TSH)\nVitamin B12\nVitamin D (25-OH)\nC-Reactive Protein (CRP)\nElectrolytes\nUrine Routine Examination',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '10–12 hours fasting required.',
      home_collection: 'Available across Indore.',
      report_availability: 'Reports available within 24–36 hours.',
      is_active: 1,
    },
    {
      id: 5,
      name: 'Full Body Checkup',
      slug: 'fullbody',
      detail: 'Full Body + Diabetes & Thyroid',
      description: 'Comprehensive full body screening with dedicated diabetes and thyroid profiling.',
      price: 5499,
      image_path: 'img/full body.png',
      included_tests: 'Metabolic & Diabetes:\nBlood Sugar - Fasting\nBlood Sugar - PP\nHbA1c\nOrgan Function:\nLiver Function Test (LFT)\nKidney Function Test (KFT)\nLipid Profile\nThyroid Profile (T3, T4, TSH)\nVitamins & Blood:\nComplete Blood Count (CBC)\nVitamin B12\nVitamin D (25-OH)',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '10–12 hours overnight fasting required.',
      home_collection: 'Available across Indore.',
      report_availability: 'Reports available within 24–48 hours.',
      is_active: 1,
    },
    {
      id: 6,
      name: 'Liver & Kidney Health Checkup',
      slug: 'liverkidney',
      detail: 'Full Body + Liver & Kidney',
      description: 'Focused organ panel combining full body evaluation with comprehensive liver and renal markers.',
      price: 6999,
      image_path: 'img/checkup.png',
      included_tests: 'Complete Blood Count (CBC)\nLiver Function Test (LFT)\nKidney Function Test (KFT)\nElectrolytes\nSerum Creatinine\nUric Acid\nLipid Profile\nHbA1c\nThyroid Profile (T3, T4, TSH)\nUrine Routine Examination',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '10–12 hours fasting required.',
      home_collection: 'Available across Indore.',
      report_availability: 'Reports available within 24–48 hours.',
      is_active: 1,
    },
    {
      id: 7,
      name: 'Cardiac Health Checkup',
      slug: 'cardiac',
      detail: 'Full Body + Cardiac Tests',
      description: 'Heart-focused diagnostic package with lipid profile, CRP, diabetes, and vital organ markers.',
      price: 7999,
      image_path: 'img/cardiac.png',
      included_tests: 'Lipid Profile\nC-Reactive Protein (CRP)\nHbA1c\nComplete Blood Count (CBC)\nLiver Function Test (LFT)\nKidney Function Test (KFT)\nElectrolytes\nThyroid Profile (T3, T4, TSH)\nVitamin D (25-OH)',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '12 hours overnight fasting required.',
      home_collection: 'Available across Indore.',
      report_availability: 'Reports available within 24–48 hours.',
      is_active: 1,
    },
    {
      id: 8,
      name: 'Senior Citizen Health Checkup',
      slug: 'senior',
      detail: 'Full Body + Heart, Liver & Kidney',
      description: 'Complete preventive package tailored for senior citizens covering heart, liver, kidney, bone, and vitamin health.',
      price: 9999,
      image_path: 'img/senior.png',
      included_tests: 'Complete Blood Count (CBC)\nHbA1c & Blood Sugar\nLipid Profile\nLiver Function Test (LFT)\nKidney Function Test (KFT)\nThyroid Profile (T3, T4, TSH)\nVitamin B12 & Vitamin D (25-OH)\nSerum Calcium & Iron\nC-Reactive Protein (CRP)\nElectrolytes\nUrine Routine Examination',
      sample_required: 'Blood and urine samples.',
      fasting_instructions: '10–12 hours overnight fasting required.',
      home_collection: 'Priority home sample collection available.',
      report_availability: 'Reports available within 24–48 hours.',
      is_active: 1,
    },
  ],

  labTests: [
    { id: 1, name: 'Complete Blood Count (CBC)', category: 'Blood Tests', description: 'Measures red blood cells, white blood cells, and platelets.', price: 250, is_active: 1 },
    { id: 2, name: 'Hemoglobin (Hb)', category: 'Blood Tests', description: 'Measures hemoglobin concentration in blood.', price: 100, is_active: 1 },
    { id: 3, name: 'Blood Sugar - Fasting', category: 'Diabetes Tests', description: 'Measures fasting blood glucose level.', price: 100, is_active: 1 },
    { id: 4, name: 'Blood Sugar - PP', category: 'Diabetes Tests', description: 'Measures post-prandial blood glucose level.', price: 100, is_active: 1 },
    { id: 5, name: 'HbA1c', category: 'Diabetes Tests', description: 'Three-month average blood sugar level.', price: 400, is_active: 1 },
    { id: 6, name: 'Liver Function Test (LFT)', category: 'Liver Tests', description: 'Assesses liver enzymes, bilirubin, and proteins.', price: 600, is_active: 1 },
    { id: 7, name: 'Kidney Function Test (KFT)', category: 'Kidney Tests', description: 'Evaluates urea, creatinine, and kidney markers.', price: 550, is_active: 1 },
    { id: 8, name: 'Lipid Profile', category: 'Heart & Lipid Tests', description: 'Cholesterol, HDL, LDL, and triglycerides.', price: 450, is_active: 1 },
    { id: 9, name: 'Thyroid Profile (T3, T4, TSH)', category: 'Thyroid Tests', description: 'Comprehensive thyroid hormone panel.', price: 500, is_active: 1 },
    { id: 10, name: 'TSH', category: 'Thyroid Tests', description: 'Thyroid stimulating hormone screening.', price: 300, is_active: 1 },
    { id: 11, name: 'C-Reactive Protein (CRP)', category: 'Heart & Lipid Tests', description: 'Inflammation marker test.', price: 400, is_active: 1 },
    { id: 12, name: 'ESR', category: 'Blood Tests', description: 'Erythrocyte sedimentation rate.', price: 200, is_active: 1 },
    { id: 13, name: 'Serum Creatinine', category: 'Kidney Tests', description: 'Kidney filtration indicator.', price: 200, is_active: 1 },
    { id: 14, name: 'Uric Acid', category: 'Kidney Tests', description: 'Measures serum uric acid levels.', price: 200, is_active: 1 },
    { id: 15, name: 'Serum Calcium', category: 'Vitamin & Mineral Tests', description: 'Measures blood calcium levels.', price: 250, is_active: 1 },
    { id: 16, name: 'Serum Iron', category: 'Vitamin & Mineral Tests', description: 'Measures iron levels in blood.', price: 350, is_active: 1 },
    { id: 17, name: 'Vitamin B12', category: 'Vitamin & Mineral Tests', description: 'Assesses Vitamin B12 levels.', price: 700, is_active: 1 },
    { id: 18, name: 'Vitamin D (25-OH)', category: 'Vitamin & Mineral Tests', description: 'Measures 25-hydroxy Vitamin D.', price: 900, is_active: 1 },
    { id: 19, name: 'Urine Routine Examination', category: 'Urine Tests', description: 'Routine physical, chemical, and microscopic urine test.', price: 150, is_active: 1 },
    { id: 20, name: 'Electrolytes', category: 'Kidney Tests', description: 'Sodium, potassium, and chloride levels.', price: 500, is_active: 1 },
  ],

  categoryBundles: [
    { id: 1, name: 'Blood Tests', included_tests: 'Complete Blood Count (CBC), Hemoglobin (Hb), ESR, Peripheral Smear', description: 'General blood health tests.', price: 899, is_active: 1 },
    { id: 2, name: 'Diabetes Tests', included_tests: 'Blood Sugar - Fasting, Blood Sugar - PP, HbA1c', description: 'Complete diabetes monitoring panel.', price: 599, is_active: 1 },
    { id: 3, name: 'Liver Tests', included_tests: 'Liver Function Test (LFT), Bilirubin, SGOT, SGPT, Alkaline Phosphatase', description: 'Comprehensive liver health bundle.', price: 999, is_active: 1 },
    { id: 4, name: 'Kidney Tests', included_tests: 'Kidney Function Test (KFT), Serum Creatinine, Uric Acid, Electrolytes', description: 'Complete renal screening bundle.', price: 899, is_active: 1 },
    { id: 5, name: 'Thyroid Tests', included_tests: 'Thyroid Profile (T3, T4, TSH), Free T3, Free T4', description: 'Complete thyroid function bundle.', price: 799, is_active: 1 },
    { id: 6, name: 'Vitamin & Mineral Tests', included_tests: 'Vitamin B12, Vitamin D (25-OH), Serum Calcium, Serum Iron', description: 'Essential vitamin and mineral panel.', price: 1599, is_active: 1 },
    { id: 7, name: 'Heart & Lipid Tests', included_tests: 'Lipid Profile, C-Reactive Protein (CRP), Total Cholesterol', description: 'Cardiovascular risk screening bundle.', price: 699, is_active: 1 },
    { id: 8, name: 'Urine Tests', included_tests: 'Urine Routine Examination, Urine Microalbumin, Urine Culture', description: 'Comprehensive urine screening.', price: 499, is_active: 1 },
  ],

  bookings: [
    {
      id: 1,
      booking_reference: 'VR1000000000000001',
      user_id: 1,
      full_name: 'Aarav Sharma',
      phone: '9876543210',
      patient_count: 1,
      test_type: 'packages',
      test_name: 'Basic Health Checkup',
      collection_type: 'home',
      preferred_date: futureDateStr(2),
      preferred_time: '10:30',
      address: '42 Vijay Nagar, Indore, MP 452010',
      additional_message: 'Morning collection preferred',
      status: 'confirmed',
      payment_status: 'unpaid',
      payment_reference: null,
      created_at: nowIso(),
      updated_at: nowIso(),
    },
    {
      id: 2,
      booking_reference: 'VR1000000000000002',
      user_id: 1,
      full_name: 'Aarav Sharma',
      phone: '9876543210',
      patient_count: 1,
      test_type: 'individual',
      test_name: 'Complete Blood Count (CBC)',
      collection_type: 'centre',
      preferred_date: futureDateStr(4),
      preferred_time: '11:00',
      address: 'Visit Centre',
      additional_message: null,
      status: 'pending',
      payment_status: 'unpaid',
      payment_reference: 'DEMO-ONLY',
      created_at: nowIso(),
      updated_at: nowIso(),
    },
  ],

  contactEnquiries: [
    {
      id: 1,
      user_id: 1,
      full_name: 'Aarav Sharma',
      email: 'patient@vrpathlabs.com',
      phone: '9876543210',
      subject: 'Home Sample Collection',
      message: 'Is home sample collection available at 10:00 AM in Vijay Nagar?',
      status: 'resolved',
      admin_reply: 'Yes, home sample collection is available starting at 10:00 AM in Vijay Nagar.',
      replied_at: nowIso(),
      created_at: nowIso(),
      updated_at: nowIso(),
    },
  ],

  labReports: [
    {
      id: 1,
      booking_id: 1,
      uploaded_by: 2,
      original_filename: 'Basic_Health_Checkup_Report.pdf',
      storage_key: 'seed_report_1.pdf',
      mime_type: 'application/pdf',
      file_size_bytes: seedPdfBuffer.length,
      sha256_hash: crypto.createHash('sha256').update(seedPdfBuffer).digest('hex'),
      buffer: seedPdfBuffer,
      created_at: nowIso(),
    },
  ],

  adminAuditLogs: [
    {
      id: 1,
      admin_user_id: 2,
      action: 'booking_status_updated',
      entity_type: 'booking',
      entity_id: 1,
      created_at: nowIso(),
    },
  ],

  passwordResetOtps: [],
  customerLoginAttempts: [],
  adminLoginAttempts: [],
  signupAttempts: [],

  nextIds: {
    user: () => nextUserId++,
    package: () => nextPackageId++,
    labTest: () => nextLabTestId++,
    bundle: () => nextBundleId++,
    booking: () => nextBookingId++,
    enquiry: () => nextEnquiryId++,
    report: () => nextReportId++,
    audit: () => nextAuditId++,
    otp: () => nextOtpId++,
  },
  nowIso,
};

const isTestRun =
  process.env.NODE_ENV === 'test' ||
  process.execArgv.some((arg) => arg === '--test') ||
  process.argv.some((arg) => arg.endsWith('.test.js'));

// Demo credentials are only valid in the explicit automated test environment.
function disableDemoAccounts() {
  if (isTestRun) return;
  for (const user of store.users) {
    if (['admin@vrpathlabs.com','patient@vrpathlabs.com'].includes(user.email)) {
      user.is_active=0;
      user.password_hash='';
    }
  }
}
function syncCounters() {
  const maxId = (arr) => arr.reduce((m, r) => Math.max(m, Number(r?.id || 0)), 0);
  nextUserId = Math.max(nextUserId, maxId(store.users) + 1);
  nextPackageId = Math.max(nextPackageId, maxId(store.healthPackages) + 1);
  nextLabTestId = Math.max(nextLabTestId, maxId(store.labTests) + 1);
  nextBundleId = Math.max(nextBundleId, maxId(store.categoryBundles) + 1);
  nextBookingId = Math.max(nextBookingId, maxId(store.bookings) + 1);
  nextEnquiryId = Math.max(nextEnquiryId, maxId(store.contactEnquiries) + 1);
  nextReportId = Math.max(nextReportId, maxId(store.labReports) + 1);
  nextAuditId = Math.max(nextAuditId, maxId(store.adminAuditLogs) + 1);
  nextOtpId = Math.max(nextOtpId, maxId(store.passwordResetOtps) + 1);
}

export function saveStore() {
  if (isTestRun) return;
  try {
    const serializable = {
      users: store.users,
      healthPackages: store.healthPackages,
      labTests: store.labTests,
      categoryBundles: store.categoryBundles,
      bookings: store.bookings,
      contactEnquiries: store.contactEnquiries,
      labReports: store.labReports.map(({ buffer, ...meta }) => meta),
      adminAuditLogs: store.adminAuditLogs,
    };
    const tmpPath = `${dbFilePath}.tmp.${process.pid}`;
    fs.writeFileSync(tmpPath, JSON.stringify(serializable, null, 2), 'utf8');
    fs.renameSync(tmpPath, dbFilePath);
  } catch (err) {
    console.error('Failed to persist store:', err);
  }
}

export function saveReportFile(storageKey, buffer) {
  if (isTestRun) return;
  const safeKey = path.basename(String(storageKey || ''));
  if (!safeKey || !/^[a-zA-Z0-9._-]+$/.test(safeKey)) return;
  try {
    fs.mkdirSync(uploadsDir, { recursive: true });
    fs.writeFileSync(path.join(uploadsDir, safeKey), buffer);
  } catch (err) {
    console.error('Failed to write report PDF:', err);
  }
}

export function readReportFile(report) {
  if (!report) return null;
  if (Buffer.isBuffer(report.buffer)) return report.buffer;
  if (report.storage_key === 'seed_report_1.pdf') return seedPdfBuffer;
  const safeKey = path.basename(String(report.storage_key || ''));
  if (!safeKey || !/^[a-zA-Z0-9._-]+$/.test(safeKey)) return null;
  try {
    const filePath = path.join(uploadsDir, safeKey);
    if (fs.existsSync(filePath)) {
      const buf = fs.readFileSync(filePath);
      report.buffer = buf;
      return buf;
    }
  } catch (err) {
    console.error('Failed to read report PDF:', err);
  }
  return null;
}

if (!isTestRun && fs.existsSync(dbFilePath)) {
  try {
    const parsed = JSON.parse(fs.readFileSync(dbFilePath, 'utf8'));
    if (Array.isArray(parsed.users) && parsed.users.length > 0) store.users = parsed.users;
    if (Array.isArray(parsed.healthPackages) && parsed.healthPackages.length > 0) store.healthPackages = parsed.healthPackages;
    if (Array.isArray(parsed.labTests) && parsed.labTests.length > 0) store.labTests = parsed.labTests;
    if (Array.isArray(parsed.categoryBundles) && parsed.categoryBundles.length > 0) store.categoryBundles = parsed.categoryBundles;
    if (Array.isArray(parsed.bookings)) store.bookings = parsed.bookings;
    if (Array.isArray(parsed.contactEnquiries)) store.contactEnquiries = parsed.contactEnquiries;
    if (Array.isArray(parsed.labReports)) {
      store.labReports = parsed.labReports.map((r) => ({
        ...r,
        buffer: r.storage_key === 'seed_report_1.pdf' ? seedPdfBuffer : undefined,
      }));
    }
    if (Array.isArray(parsed.adminAuditLogs)) store.adminAuditLogs = parsed.adminAuditLogs;
    syncCounters();
  } catch (err) {
    console.error('Failed to load persisted store, using seed data:', err);
  }
}


disableDemoAccounts();
