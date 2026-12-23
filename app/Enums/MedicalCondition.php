<?php

namespace App\Enums;

/** "Antecedentes" of the patient (shared by every doctor). */
enum MedicalCondition: string
{
    case Hypertension = 'hypertension';
    case Hepatitis = 'hepatitis';
    case Anemia = 'anemia';
    case Smoker = 'smoker';
    case Diabetes = 'diabetes';
    case KidneyDisease = 'kidney_disease';
    case GastricUlcers = 'gastric_ulcers';
    case Osteoporosis = 'osteoporosis';
    case Cancer = 'cancer';
    case RadiationChemotherapy = 'radiation_chemotherapy';
    case HeartDisease = 'heart_disease';
    case DrugAllergy = 'drug_allergy';

    public function label(): string
    {
        return match ($this) {
            self::Hypertension => 'HTA',
            self::Hepatitis => 'Hepatitis',
            self::Anemia => 'Anemia',
            self::Smoker => 'Fumador',
            self::Diabetes => 'Diabetes',
            self::KidneyDisease => 'Problemas renales',
            self::GastricUlcers => 'Úlceras / gastritis',
            self::Osteoporosis => 'Osteoporosis',
            self::Cancer => 'Cáncer',
            self::RadiationChemotherapy => 'Radiación / quimioterapia',
            self::HeartDisease => 'Problemas cardíacos',
            self::DrugAllergy => 'Alergia a medicamentos',
        };
    }
}
